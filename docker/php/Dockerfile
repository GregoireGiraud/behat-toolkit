ARG PHP_VERSION=8.5.13
ARG COMPOSER_VERSION=2
FROM composer:${COMPOSER_VERSION} AS composer
FROM php:${PHP_VERSION}-cli-alpine

RUN apk add --no-cache bash git make unzip \
    && if ! php -m | grep -qx mbstring; then \
        apk add --no-cache oniguruma; \
        apk add --no-cache --virtual .mbstring-build-deps $PHPIZE_DEPS oniguruma-dev; \
        docker-php-ext-install -j"$(nproc)" mbstring; \
        apk del .mbstring-build-deps; \
    fi \
    && php -r 'foreach (["dom", "mbstring", "pdo_sqlite", "xmlwriter"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing extension: $ext\n"); exit(1); } }'
COPY --from=composer /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
