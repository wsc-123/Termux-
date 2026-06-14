#!/data/data/com.termux/files/usr/bin/sh

BOOT_LOCK="$HOME/.openclaw/run/boot.lock"
mkdir -p "$HOME/.local/bin" "$HOME/.openclaw/run"

if [ -f "$BOOT_LOCK" ]; then
    LOCK_PID=$(cat "$BOOT_LOCK" 2>/dev/null)
    if [ -n "$LOCK_PID" ] && kill -0 "$LOCK_PID" 2>/dev/null; then
        exit 0
    fi
fi
printf '%s' "$$" > "$BOOT_LOCK"

PREFIX_DIR="/data/data/com.termux/files/usr"
NODE_BIN="$PREFIX_DIR/bin/node"
OPENCLAW_ENTRY="$PREFIX_DIR/lib/node_modules/openclaw/openclaw.mjs"
export PATH="$PREFIX_DIR/bin:${PATH:-}"
if [ -z "${LD_PRELOAD:-}" ] && [ -r "$PREFIX_DIR/lib/libtermux-exec-ld-preload.so" ]; then
    export LD_PRELOAD="$PREFIX_DIR/lib/libtermux-exec-ld-preload.so"
fi

BOOT_LOG="$HOME/data/boot-check.log"

log() {
    mkdir -p "$HOME/data"
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >> "$BOOT_LOG"
}

check_pgrep() {
    label="$1"
    pattern="$2"

    if ! command -v pgrep >/dev/null 2>&1; then
        log "SKIP $label process check: pgrep unavailable"
        return
    fi

    if pgrep -f "$pattern" >/dev/null 2>&1; then
        log "OK $label process is running"
    else
        log "WARN $label process is not running"
    fi
}

check_tcp() {
    label="$1"
    port="$2"

    if ! command -v python >/dev/null 2>&1; then
        log "SKIP $label port check: python unavailable"
        return
    fi

    if python -c 'import socket, sys; s=socket.create_connection(("127.0.0.1", int(sys.argv[1])), 2); s.close()' "$port" >/dev/null 2>&1; then
        log "OK $label listens on $port"
    else
        log "WARN $label is not listening on $port"
    fi
}

check_sshd_ready() {
    if ! command -v python >/dev/null 2>&1; then
        log "SKIP sshd banner check: python unavailable"
        return 0
    fi

    python - <<'PY'
import socket
import sys

try:
    s = socket.create_connection(('127.0.0.1', 8022), 2)
    s.settimeout(2)
    banner = s.recv(128)
    s.close()
except OSError:
    sys.exit(1)

sys.exit(0 if banner.startswith(b'SSH-') else 1)
PY
}

restart_sshd_if_needed() {
    if check_sshd_ready; then
        log "OK sshd banner check passed"
        return
    fi

    log "WARN sshd banner check failed; restarting sshd"
    pkill -x sshd >/dev/null 2>&1 || true
    sleep 1
    sshd >/dev/null 2>&1 || log "WARN sshd restart failed"

    if check_sshd_ready; then
        log "OK sshd recovered after restart"
    else
        log "WARN sshd still failed after restart"
    fi
}

start_openclaw_gateway() {
    mkdir -p "$HOME/.openclaw/logs"

    if command -v pgrep >/dev/null 2>&1 && pgrep -f "openclaw.*gateway|openclaw.mjs gateway run" >/dev/null 2>&1; then
        log "OK openclaw gateway already running"
        return
    fi

    log "INFO starting openclaw gateway (attempt)"
    if [ -x "$NODE_BIN" ] && [ -f "$OPENCLAW_ENTRY" ]; then
        nohup "$NODE_BIN" "$OPENCLAW_ENTRY" gateway run > "$HOME/.openclaw/logs/gateway.log" 2>&1 &
        GW_PID=$!
        log "OK started openclaw gateway via node pid=$GW_PID"
    elif command -v openclaw >/dev/null 2>&1; then
        nohup openclaw gateway run > "$HOME/.openclaw/logs/gateway.log" 2>&1 &
        GW_PID=$!
        log "OK started openclaw gateway via PATH pid=$GW_PID"
    else
        log "WARN openclaw gateway not started: openclaw entry missing"
        return
    fi

    sleep 5
    if kill -0 "$GW_PID" 2>/dev/null; then
        log "OK openclaw gateway pid=$GW_PID still alive after 5s"
    else
        log "WARN openclaw gateway pid=$GW_PID died within 5s, retrying"
        if [ -x "$NODE_BIN" ] && [ -f "$OPENCLAW_ENTRY" ]; then
            nohup "$NODE_BIN" "$OPENCLAW_ENTRY" gateway run > "$HOME/.openclaw/logs/gateway.log" 2>&1 &
            GW_PID=$!
            log "OK retried openclaw gateway via node pid=$GW_PID"
        fi
    fi
}

log "boot sequence started"
termux-wake-lock >/dev/null 2>&1 || log "WARN termux-wake-lock failed"
sshd >/dev/null 2>&1 || log "WARN sshd failed or already running"
restart_sshd_if_needed

if [ -x "$HOME/.local/bin/install-guestbook-backup-cron.sh" ]; then
    nohup "$HOME/.local/bin/install-guestbook-backup-cron.sh" > /dev/null 2>&1 &
else
    log "WARN install-guestbook-backup-cron.sh is missing or not executable"
fi
nohup "$HOME/.local/bin/start-web-stack.sh" > /dev/null 2>&1 &
nohup mosquitto -c "$HOME/mosquitto/mosquitto.conf" > "$HOME/mosquitto/startup.log" 2>&1 &
sleep 2
pkill -f "bridge_matrix.py" >/dev/null 2>&1 || true
pkill -f "bridge_led.py" >/dev/null 2>&1 || true
nohup python "$HOME/stm32-bridge/bridge_matrix.py" > "$HOME/stm32-bridge/bridge.log" 2>&1 &
if [ -f "$HOME/stm32-bridge/bridge_led.py" ]; then
    nohup python "$HOME/stm32-bridge/bridge_led.py" > "$HOME/stm32-bridge/bridge_led.log" 2>&1 &
else
    log "WARN bridge_led.py is missing"
fi
if [ -x "$HOME/.local/bin/cloudflared-watchdog.sh" ]; then
    pkill -f "cloudflared-watchdog.sh" >/dev/null 2>&1 || true
    nohup "$HOME/.local/bin/cloudflared-watchdog.sh" > /dev/null 2>&1 &
else
    log "WARN cloudflared-watchdog.sh is missing or not executable"
fi
sleep 3
start_openclaw_gateway
sleep 10
if [ -x "$HOME/.local/bin/start-wechat-openclaw-bridge.sh" ]; then
    nohup "$HOME/.local/bin/start-wechat-openclaw-bridge.sh" > /dev/null 2>&1 &
else
    log "WARN start-wechat-openclaw-bridge.sh is missing or not executable"
fi

sleep 5
check_pgrep "sshd" "sshd"
check_tcp "sshd" 8022
restart_sshd_if_needed
check_pgrep "nginx" "nginx"
check_tcp "nginx" 8080
check_pgrep "php-cgi" "php-cgi -b 127.0.0.1:9000"
check_tcp "php-cgi" 9000
check_pgrep "mosquitto" "mosquitto"
check_tcp "mosquitto tcp" 1883
check_tcp "mosquitto websocket" 9001
check_pgrep "stm32 bridge" "bridge_matrix.py"
check_tcp "stm32 bridge" 8101
check_pgrep "led bridge" "bridge_led.py"
check_tcp "led bridge" 8102
check_pgrep "cloudflared watchdog" "cloudflared-watchdog.sh"
check_pgrep "openclaw gateway" "openclaw.*gateway"
check_pgrep "wechat openclaw bridge" "wechat-openclaw-bridge.mjs"
log "boot sequence checks finished"

rm -f "$BOOT_LOCK"
