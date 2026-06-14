#!/data/data/com.termux/files/usr/bin/sh

HOME_DIR="/data/data/com.termux/files/home"
PREFIX_DIR="/data/data/com.termux/files/usr"
WEB_ROOT="$HOME_DIR/www"
DATA_DIR="$HOME_DIR/data"
PHP_TMP="$PREFIX_DIR/tmp"
NGINX_HOME="$HOME_DIR/.nginx"
NGINX_CONFIG="$HOME_DIR/nginx.termux.conf"
PHP_CGI_LOG="$HOME_DIR/php-cgi.log"

mkdir -p "$NGINX_HOME/run" "$NGINX_HOME/logs" "$NGINX_HOME/client_temp" "$NGINX_HOME/fastcgi_temp" "$DATA_DIR" "$PHP_TMP"

pkill -f "php .*0.0.0.0:8080" >/dev/null 2>&1
pkill -f "php-cgi -b 127.0.0.1:9000" >/dev/null 2>&1
nginx -s quit -c "$NGINX_CONFIG" >/dev/null 2>&1
pkill -x nginx >/dev/null 2>&1

sleep 1

env PHP_FCGI_CHILDREN="${PHP_FCGI_CHILDREN:-4}" \
    PHP_FCGI_MAX_REQUESTS="${PHP_FCGI_MAX_REQUESTS:-500}" \
    nohup php-cgi -b 127.0.0.1:9000 \
        -d cgi.fix_pathinfo=1 \
        -d upload_max_filesize=5M \
        -d post_max_size=8M \
        -d expose_php=0 \
        -d "session.save_path=$PHP_TMP" \
        -d "upload_tmp_dir=$PHP_TMP" \
        -d "sys_temp_dir=$PHP_TMP" \
        -d "open_basedir=$WEB_ROOT/:$DATA_DIR/:$PHP_TMP/" \
        -d "user_ini.filename=" \
        > "$PHP_CGI_LOG" 2>&1 < /dev/null &

sleep 2

nginx -c "$NGINX_CONFIG"
