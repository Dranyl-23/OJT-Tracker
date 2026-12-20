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

# --- Stage 2: API runtime (PHP 8.4 FPM + Nginx + OPcache + GD, non-root) -----
FROM php:8.4-fpm-alpine

WORKDIR /var/www/html

# Runtime libs for GD (JPEG/PNG/WebP resizing + metadata stripping), Nginx reverse
# front-end to local php-fpm, and su-exec for dropping privileges cleanly.
# dom/xml/mbstring/openssl/curl/pdo_sqlite are compiled into the base image.
RUN apk add --no-cache \
        ca-certificates \
        nginx \
        su-exec \
        freetype \
        libjpeg-turbo \
        libpng \
        libwebp \
        libzip \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd exif pdo_mysql opcache pcntl posix zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=vendor /app /var/www/html

COPY docker/php.ini /usr/local/etc/php/conf.d/99-ojt.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-ojt.conf
COPY docker/nginx.conf /etc/nginx/ojt-backend.conf
COPY docker/entrypoint.sh /usr/local/bin/ojt-entrypoint
COPY docker/start-web.sh /usr/local/bin/ojt-start-web

RUN chmod 644 /etc/nginx/ojt-backend.conf \
    && chmod +x /usr/local/bin/ojt-entrypoint /usr/local/bin/ojt-start-web

EXPOSE 8000

ENTRYPOINT ["ojt-entrypoint"]
CMD ["ojt-start-web"]
