#!/data/data/com.termux/files/usr/bin/sh

set -u

HOME_DIR="${HOME:-/data/data/com.termux/files/home}"
BACKUP_SCRIPT="$HOME_DIR/.local/bin/guestbook-backup.sh"
LOG_DIR="$HOME_DIR/backups"
LOG_FILE="$LOG_DIR/guestbook-backup.log"
MARKER="# remi guestbook sqlite backup"
JOB="20 3 * * * $BACKUP_SCRIPT >/dev/null 2>&1"

log() {
    mkdir -p "$LOG_DIR"
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >> "$LOG_FILE"
}

if [ ! -x "$BACKUP_SCRIPT" ]; then
    log "cron install skipped: $BACKUP_SCRIPT is missing or not executable"
    exit 0
fi

if ! command -v crontab >/dev/null 2>&1; then
    log "cron install skipped: crontab is unavailable; install cronie in Termux"
    "$BACKUP_SCRIPT" >/dev/null 2>&1 || true
    exit 0
fi

TMP_CRON="$(mktemp)"
crontab -l 2>/dev/null | sed "/^$MARKER$/,+1d" > "$TMP_CRON"

{
    cat "$TMP_CRON"
    printf '%s\n' "$MARKER"
    printf '%s\n' "$JOB"
} | crontab -

rm -f "$TMP_CRON"

if command -v crond >/dev/null 2>&1; then
    if command -v pgrep >/dev/null 2>&1 && pgrep -x crond >/dev/null 2>&1; then
        :
    else
        crond
    fi
fi

"$BACKUP_SCRIPT" >/dev/null 2>&1 || true
log "cron installed: $JOB"
