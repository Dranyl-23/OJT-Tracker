# syntax=docker/dockerfile:1

# --- Stage 1: production Composer dependencies ------------------------------
FROM composer:2 AS vendor

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --no-autoloader \
    --prefer-dist

COPY . .

RUN composer dump-autoload --no-dev --optimize --no-interaction --no-scripts

# --- Stage 2: API runtime (PHP 8.4 CLI, non-root) ----------------------------
FROM php:8.4-cli-alpine

WORKDIR /var/www/html

# pdo_mysql for MySQL; pcntl/posix let artisan serve honour
# PHP_CLI_SERVER_WORKERS; su-exec drops privileges in the entrypoint.
# mbstring, dom, xml, openssl, curl and pdo_sqlite are compiled into the
# official php:8.4-cli-alpine image (dompdf + Laravel need them).
RUN apk add --no-cache su-exec \
    && docker-php-ext-install pdo_mysql pcntl posix \
    && printf "upload_max_filesize = 6M\npost_max_size = 8M\n" > /usr/local/etc/php/conf.d/uploads.ini

COPY --from=vendor /app /var/www/html

COPY docker/entrypoint.sh /usr/local/bin/ojt-entrypoint
RUN chmod +x /usr/local/bin/ojt-entrypoint

EXPOSE 8000

ENTRYPOINT ["ojt-entrypoint"]
# Single-server local/demo runtime for Compose. For public production traffic
# put php-fpm + nginx (or Laravel Cloud) in front; see docs/06-deployment-and-backup.md.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
