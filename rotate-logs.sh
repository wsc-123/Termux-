#!/data/data/com.termux/files/usr/bin/sh
# Rotate nginx access.log (keep 7), clean visits.log older than 30 days

NGINX_LOGS=/data/data/com.termux/files/home/.nginx/logs
NGINX_CONFIG=/data/data/com.termux/files/home/nginx.termux.conf
VISITS_LOG=/data/data/com.termux/files/home/data/visits.log
MAX_AGE_DAYS=30
KEEP_COPIES=7

# --- Rotate nginx access.log ---
cd "$NGINX_LOGS" || exit 1
rm -f "access.log.$((KEEP_COPIES - 1)).gz" "access.log.$KEEP_COPIES.gz"
i=$((KEEP_COPIES - 1))
while [ $i -gt 0 ]; do
    prev=$((i - 1))
    [ -f "access.log.$prev.gz" ] && mv "access.log.$prev.gz" "access.log.$i.gz"
    i=$prev
done
if [ -f access.log ] && [ -s access.log ]; then
    gzip -c access.log > access.log.0.gz
    truncate -s 0 access.log 2>/dev/null || : > access.log
fi

# --- Trim visits.log: keep only last N days ---
if [ -f "$VISITS_LOG" ]; then
    cutoff=$(date -d "-${MAX_AGE_DAYS} days" +%Y-%m-%d 2>/dev/null)
    if [ -n "$cutoff" ]; then
        tmp="${VISITS_LOG}.tmp"
        awk -v cutoff="$cutoff" '
            {
                pos = index($0, "\"time\":\"")
                if (pos == 0) {
                    print
                    next
                }

                day = substr($0, pos + 8, 10)
                if (day >= cutoff) {
                    print
                }
            }
        ' "$VISITS_LOG" > "$tmp" 2>/dev/null && mv "$tmp" "$VISITS_LOG"
    fi
fi
