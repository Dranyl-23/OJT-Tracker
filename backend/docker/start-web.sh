#!/bin/sh
# Runs php-fpm + internal nginx masters cleanly so stderr logs bind reliably,
# while both pools execute request workers as the unprivileged www-data user.
set -eu

mkdir -p \
    /var/lib/nginx/logs \
    /tmp/nginx-client-body \
    /tmp/nginx-proxy \
    /tmp/nginx-fastcgi \
    /tmp/nginx-uwsgi \
    /tmp/nginx-scgi

chown -R www-data:www-data \
    /tmp/nginx-client-body \
    /tmp/nginx-proxy \
    /tmp/nginx-fastcgi \
    /tmp/nginx-uwsgi \
    /tmp/nginx-scgi

php-fpm -F &
FPM_PID=$!

nginx -e stderr -c /etc/nginx/ojt-backend.conf -g "daemon off;" &
NGINX_PID=$!

shutdown() {
    kill -TERM "$NGINX_PID" "$FPM_PID" 2>/dev/null || true
    wait "$NGINX_PID" 2>/dev/null || true
    wait "$FPM_PID" 2>/dev/null || true
    exit 0
}

trap shutdown INT TERM QUIT

while kill -0 "$FPM_PID" 2>/dev/null && kill -0 "$NGINX_PID" 2>/dev/null; do
    sleep 1
done

kill -TERM "$NGINX_PID" "$FPM_PID" 2>/dev/null || true
wait || true
exit 1
