#!/data/data/com.termux/files/usr/bin/sh

set -eu

HOME_DIR="${HOME:-/data/data/com.termux/files/home}"
STAGE_DIR="$HOME_DIR/.deploy-remi"
BACKUP_DIR="$HOME_DIR/data/bridge-led-backup-$(date +%Y%m%d-%H%M%S)"

python -m py_compile "$STAGE_DIR/bridge_led.py"
sh -n "$STAGE_DIR/start-sshd.termux.sh"

mkdir -p "$BACKUP_DIR"
cp "$HOME_DIR/.termux/boot/start-sshd" "$BACKUP_DIR/start-sshd.bak" 2>/dev/null || true
cp "$HOME_DIR/mosquitto/acl" "$BACKUP_DIR/acl.bak" 2>/dev/null || true
cp "$HOME_DIR/stm32-bridge/bridge_led.py" "$BACKUP_DIR/bridge_led.py.bak" 2>/dev/null || true

cp "$STAGE_DIR/bridge_led.py" "$HOME_DIR/stm32-bridge/bridge_led.py"
cp "$STAGE_DIR/start-sshd.termux.sh" "$HOME_DIR/.termux/boot/start-sshd"
cp "$STAGE_DIR/mosquitto.acl" "$HOME_DIR/mosquitto/acl"
chmod +x "$HOME_DIR/stm32-bridge/bridge_led.py" "$HOME_DIR/.termux/boot/start-sshd"

pkill -f bridge_led.py 2>/dev/null || true
nohup python "$HOME_DIR/stm32-bridge/bridge_led.py" > "$HOME_DIR/stm32-bridge/bridge_led.log" 2>&1 &

sleep 2
pgrep -f bridge_led.py >/dev/null
python -c 'import socket; s=socket.create_connection(("127.0.0.1", 8102), 2); s.close()'

printf 'backup=%s\n' "$BACKUP_DIR"
