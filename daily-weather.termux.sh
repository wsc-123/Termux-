#!/data/data/com.termux/files/usr/bin/sh
# Daily weather push for Termux. Keep this independent from OpenClaw agent runs:
# weather should be a small cron task, not a multi-tool model session.

PREFIX_DIR="/data/data/com.termux/files/usr"
TERMUX_EXEC_LIB="$PREFIX_DIR/lib/libtermux-exec-ld-preload.so"

# cron starts with a minimal environment; without LD_PRELOAD, Termux shebang
# rewriting can fail for commands that use /usr/bin/env.
if [ -z "${LD_PRELOAD:-}" ] && [ -r "$TERMUX_EXEC_LIB" ]; then
    exec "$PREFIX_DIR/bin/env" LD_PRELOAD="$TERMUX_EXEC_LIB" "$0" "$@"
fi

set -eu

HOME_DIR="/data/data/com.termux/files/home"
LOG="$HOME_DIR/.openclaw/logs/daily-weather.log"
CITY_QUERY="${DAILY_WEATHER_CITY_QUERY:-Beijing}"
CITY_LABEL="${DAILY_WEATHER_CITY_LABEL:-北京}"
WEATHER_LATITUDE="${DAILY_WEATHER_LATITUDE:-39.9042}"
WEATHER_LONGITUDE="${DAILY_WEATHER_LONGITUDE:-116.4074}"
OPEN_METEO_URL="https://api.open-meteo.com/v1/forecast?latitude=${WEATHER_LATITUDE}&longitude=${WEATHER_LONGITUDE}&current=temperature_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m,relative_humidity_2m&timezone=Asia%2FShanghai"
export CITY_LABEL

mkdir -p "$(dirname "$LOG")"
printf '%s starting\n' "$(date '+%Y-%m-%d %H:%M:%S')" >> "$LOG"

fetch_wttr() {
    curl -fsS --max-time 20 \
        "https://wttr.in/$CITY_QUERY?format=%l:+%c+%t+(体感%f),+%w,+湿度%h,+降水%p&lang=zh" \
        2>> "$LOG" \
        | tr -d '\r' \
        | head -n 1 \
        | sed "s/^${CITY_QUERY}:/$CITY_LABEL:/I"
}

fetch_open_meteo() {
    curl -fsS --max-time 20 "$OPEN_METEO_URL" 2>> "$LOG" | "$PREFIX_DIR/bin/node" -e '
let raw = "";
process.stdin.on("data", c => raw += c);
process.stdin.on("end", () => {
  const weather = {
    0: "晴", 1: "大部晴朗", 2: "局部多云", 3: "多云",
    45: "雾", 48: "雾凇",
    51: "小毛毛雨", 53: "毛毛雨", 55: "较强毛毛雨",
    61: "小雨", 63: "中雨", 65: "大雨",
    66: "冻雨", 67: "强冻雨",
    71: "小雪", 73: "中雪", 75: "大雪", 77: "雪粒",
    80: "小阵雨", 81: "阵雨", 82: "强阵雨",
    85: "小阵雪", 86: "强阵雪", 95: "雷雨", 96: "雷雨伴小冰雹", 99: "雷雨伴冰雹",
  };
  const fmt = (value) => {
    const n = Number(value);
    if (!Number.isFinite(n)) return "?";
    return n.toFixed(Math.abs(n % 1) > 0.05 ? 1 : 0).replace(/\.0$/, "");
  };
  try {
    const current = JSON.parse(raw).current || {};
    const desc = weather[current.weather_code] || `天气码${current.weather_code}`;
    const city = process.env.CITY_LABEL || "本地";
    console.log(`${city}今天${desc}，${fmt(current.temperature_2m)}°C（体感${fmt(current.apparent_temperature)}°C），风速${fmt(current.wind_speed_10m)}km/h，湿度${fmt(current.relative_humidity_2m)}%，降水${fmt(current.precipitation)}mm。`);
  } catch {
    process.exit(1);
  }
});
' 2>> "$LOG"
}

TEXT="$(fetch_wttr || true)"
case "$TEXT" in
    ""|*Unknown*|*Sorry*|*DOCTYPE*|*html*|*HTML*)
        TEXT=""
        ;;
esac

if [ -z "$TEXT" ]; then
    TEXT="$(fetch_open_meteo || true)"
fi

case "$TEXT" in
    ""|*"Request timed out"*|*timeoutSeconds*|*"天气查询失败"*)
        TEXT="天气查询失败，请稍后查看天气 App。"
        ;;
esac

if [ "${DAILY_WEATHER_DRY_RUN:-0}" = "1" ]; then
    printf 'dry-run: %s\n' "$TEXT"
    printf '%s dry-run: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$(printf '%s' "$TEXT" | head -c 120)" >> "$LOG"
    exit 0
fi

"$PREFIX_DIR/bin/node" -e '
import("file:///data/data/com.termux/files/home/.openclaw/npm/node_modules/@tencent-weixin/openclaw-weixin/dist/src/auth/accounts.js").then(({listIndexedWeixinAccountIds,loadWeixinAccount})=>{
  const ids=listIndexedWeixinAccountIds();
  if(!ids.length){console.error("no weixin account");process.exit(1)}
  const acc=loadWeixinAccount(ids[0]);
  import("file:///data/data/com.termux/files/home/.openclaw/npm/node_modules/@tencent-weixin/openclaw-weixin/dist/src/messaging/send.js").then(({sendMessageWeixin})=>{
    sendMessageWeixin({to:acc.userId,text:process.argv[1],opts:{baseUrl:acc.baseUrl||"https://ilinkai.weixin.qq.com",token:acc.token,timeoutMs:15000}}).then(()=>console.log("sent")).catch(e=>{console.error(e);process.exit(1)});
  });
});
' "$TEXT" 2>&1 >> "$LOG"

printf '%s done: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$(printf '%s' "$TEXT" | head -c 120)" >> "$LOG"
