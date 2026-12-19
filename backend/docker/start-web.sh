#!/bin/sh
# Runs php-fpm + internal nginx as the unprivileged app user with clean shutdown
# handling for SIGTERM/SIGINT from Docker.
set -eu

mkdir -p \
    /tmp/nginx-client-body \
    /tmp/nginx-proxy \
    /tmp/nginx-fastcgi \
    /tmp/nginx-uwsgi \
    /tmp/nginx-scgi

php-fpm -F &
FPM_PID=$!

nginx -c /etc/nginx/ojt-backend.conf -g "daemon off;" &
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
