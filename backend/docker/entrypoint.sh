#!/bin/sh
# Container entrypoint for the API image: prepares writable Laravel
# directories, validates required configuration, runs migrations, caches the
# framework, then executes the CMD as the unprivileged www-data user.
set -eu

cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY is required. Generate one with:" >&2
    echo "  php -r \"echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;\"" >&2
    exit 1
fi

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

run_as_app() {
    su-exec www-data "$@"
}

echo "Discovering packages..."
run_as_app php artisan package:discover --ansi

echo "Running database migrations..."
run_as_app php artisan migrate --force --no-interaction --ansi

echo "Caching configuration, routes, views, and events..."
run_as_app php artisan optimize --ansi

exec su-exec www-data "$@"
