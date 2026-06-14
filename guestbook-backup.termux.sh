#!/data/data/com.termux/files/usr/bin/sh

set -u

HOME_DIR="${HOME:-/data/data/com.termux/files/home}"
DB_PATH="$HOME_DIR/data/guestbook.db"
BACKUP_DIR="$HOME_DIR/backups/guestbook"
LOG_FILE="$HOME_DIR/backups/guestbook-backup.log"
LOCK_DIR="$HOME_DIR/backups/.guestbook-backup.lock"

log() {
    mkdir -p "$(dirname "$LOG_FILE")"
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >> "$LOG_FILE"
}

mkdir -p "$HOME_DIR/backups"

if ! mkdir "$LOCK_DIR" 2>/dev/null; then
    log "backup skipped: another backup is running"
    exit 0
fi

cleanup() {
    rmdir "$LOCK_DIR" 2>/dev/null || true
}
trap cleanup EXIT INT TERM

if [ ! -f "$DB_PATH" ]; then
    log "backup skipped: $DB_PATH does not exist"
    exit 0
fi

mkdir -p "$BACKUP_DIR"

STAMP="$(date '+%Y%m%d')"
TARGET="$BACKUP_DIR/guestbook-$STAMP.db"
TMP="$BACKUP_DIR/.guestbook-$STAMP.db.tmp"

rm -f "$TMP"

if command -v sqlite3 >/dev/null 2>&1; then
    if ! sqlite3 "$DB_PATH" ".timeout 5000" ".backup '$TMP'"; then
        rm -f "$TMP"
        log "backup failed: sqlite3 .backup returned an error"
        exit 1
    fi
elif command -v php >/dev/null 2>&1 && php -r 'exit(class_exists("SQLite3") && method_exists("SQLite3", "backup") ? 0 : 1);' >/dev/null 2>&1; then
    if ! php -r '$src = new SQLite3($argv[1], SQLITE3_OPEN_READONLY); $dst = new SQLite3($argv[2]); if (!$src->backup($dst)) { exit(1); }' "$DB_PATH" "$TMP"; then
        rm -f "$TMP"
        log "backup failed: PHP SQLite3 backup returned an error"
        exit 1
    fi
else
    if command -v php >/dev/null 2>&1; then
        php -r '$db = new PDO("sqlite:" . $argv[1]); $db->exec("PRAGMA busy_timeout = 5000"); $db->exec("PRAGMA wal_checkpoint(FULL)");' "$DB_PATH" 2>/dev/null || true
    fi

    if ! cp -f "$DB_PATH" "$TMP"; then
        rm -f "$TMP"
        log "backup failed: cp returned an error"
        exit 1
    fi
fi

chmod 600 "$TMP" 2>/dev/null || true
mv -f "$TMP" "$TARGET"

find "$BACKUP_DIR" -maxdepth 1 -type f -name 'guestbook-*.db' | sort -r | awk 'NR > 14' | while IFS= read -r old_backup; do
    rm -f "$old_backup"
done

log "backup ok: $TARGET"
