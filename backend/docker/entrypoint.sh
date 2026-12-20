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

# Wait for MySQL to accept connections before migrating. Compose's depends_on
# handles first start, but a Docker daemon restart restarts containers without
# dependency ordering; this avoids a crash loop while MySQL is still booting.
wait_for_database() {
    attempts=0
    max_attempts="${DB_WAIT_ATTEMPTS:-60}"

    while ! run_as_app php -r '
        try {
            $options = [PDO::ATTR_TIMEOUT => 3];
            $sslCa = getenv("MYSQL_ATTR_SSL_CA");
            if (is_string($sslCa) && $sslCa !== "") {
                $sslAttr = defined("Pdo\\Mysql::ATTR_SSL_CA")
                    ? constant("Pdo\\Mysql::ATTR_SSL_CA")
                    : PDO::MYSQL_ATTR_SSL_CA;
                $options[$sslAttr] = $sslCa;
            }

            new PDO(
                sprintf(
                    "mysql:host=%s;port=%s;dbname=%s",
                    getenv("DB_HOST") ?: "127.0.0.1",
                    getenv("DB_PORT") ?: "3306",
                    getenv("DB_DATABASE") ?: ""
                ),
                getenv("DB_USERNAME") ?: "",
                getenv("DB_PASSWORD") ?: "",
                $options
            );
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage().PHP_EOL);
            exit(1);
        }
    ' 2>/dev/null; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge "$max_attempts" ]; then
            echo "ERROR: Database is not reachable after ${max_attempts} attempts." >&2
            exit 1
        fi
        echo "Waiting for database (${attempts}/${max_attempts})..."
        sleep 2
    done
}

echo "Discovering packages..."
run_as_app php artisan package:discover --ansi

if [ "${DB_CONNECTION:-mysql}" = "mysql" ]; then
    wait_for_database
fi

if [ "${ENTRYPOINT_ROLE:-web}" != "queue" ]; then
    echo "Running database migrations..."
    run_as_app php artisan migrate --force --no-interaction --ansi
fi

echo "Caching configuration, routes, views, and events..."
run_as_app php artisan optimize --ansi

# ojt-start-web opens container stderr logs as master and drops php-fpm/nginx
# worker pools to www-data; CLI commands (queue/scheduler) drop upfront here.
if [ "${1:-}" = "ojt-start-web" ]; then
    exec "$@"
fi

exec su-exec www-data "$@"
