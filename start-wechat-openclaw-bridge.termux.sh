#!/data/data/com.termux/files/usr/bin/sh

HOME_DIR="/data/data/com.termux/files/home"
PREFIX_DIR="/data/data/com.termux/files/usr"
NODE_BIN="$PREFIX_DIR/bin/node"
SCRIPT="$HOME_DIR/.local/bin/wechat-openclaw-bridge.mjs"
LOG_DIR="$HOME_DIR/.openclaw/logs"
LOG_FILE="$LOG_DIR/wechat-openclaw-bridge.log"
PID_FILE="$HOME_DIR/.openclaw/run/wechat-openclaw-bridge.pid"

export PATH="$PREFIX_DIR/bin:${PATH:-}"
if [ -z "${LD_PRELOAD:-}" ] && [ -r "$PREFIX_DIR/lib/libtermux-exec-ld-preload.so" ]; then
    export LD_PRELOAD="$PREFIX_DIR/lib/libtermux-exec-ld-preload.so"
fi

mkdir -p "$LOG_DIR" "$(dirname "$PID_FILE")"

if [ ! -f "$SCRIPT" ]; then
    printf '%s missing bridge script: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$SCRIPT" >> "$LOG_FILE"
    exit 1
fi

if [ ! -x "$NODE_BIN" ]; then
    printf '%s missing node binary: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$NODE_BIN" >> "$LOG_FILE"
    exit 1
fi

if [ -f "$PID_FILE" ]; then
    OLD_PID="$(cat "$PID_FILE" 2>/dev/null || true)"
    case "$OLD_PID" in
        ''|*[!0-9]*) OLD_PID="" ;;
    esac
    if [ -n "$OLD_PID" ] && kill -0 "$OLD_PID" >/dev/null 2>&1; then
        kill "$OLD_PID" >/dev/null 2>&1 || true
        sleep 2
    fi
fi

pkill -f "wechat-openclaw-bridge.mjs" >/dev/null 2>&1 || true
sleep 1

export OPENCLAW_STATE_DIR="${OPENCLAW_STATE_DIR:-$HOME_DIR/.openclaw}"
export WECHAT_BRIDGE_AGENT="${WECHAT_BRIDGE_AGENT:-main}"
export WECHAT_BRIDGE_AGENT_TIMEOUT="${WECHAT_BRIDGE_AGENT_TIMEOUT:-90}"
export WECHAT_BRIDGE_DEEP_MODEL="${WECHAT_BRIDGE_DEEP_MODEL:-deepseek/deepseek-chat}"
export WECHAT_BRIDGE_DEEP_THINKING="${WECHAT_BRIDGE_DEEP_THINKING:-medium}"
export WECHAT_BRIDGE_ISOLATE_SESSIONS="${WECHAT_BRIDGE_ISOLATE_SESSIONS:-0}"
export WECHAT_BRIDGE_SESSION_SUFFIX="${WECHAT_BRIDGE_SESSION_SUFFIX:-}"
export WECHAT_BRIDGE_SESSION_RESET_TURNS="${WECHAT_BRIDGE_SESSION_RESET_TURNS:-16}"
export WECHAT_BRIDGE_SESSION_RESET_IDLE_MS="${WECHAT_BRIDGE_SESSION_RESET_IDLE_MS:-1800000}"
export WECHAT_BRIDGE_CARRY_OVER_TURNS="${WECHAT_BRIDGE_CARRY_OVER_TURNS:-6}"

nohup "$NODE_BIN" "$SCRIPT" >> "$LOG_FILE" 2>&1 < /dev/null &
printf '%s\n' "$!" > "$PID_FILE"
printf '%s started wechat-openclaw-bridge pid=%s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$!" >> "$LOG_FILE"
