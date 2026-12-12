ARG PHP_VERSION=8.5.13
ARG COMPOSER_VERSION=2
FROM composer:${COMPOSER_VERSION} AS composer
FROM php:${PHP_VERSION}-cli-alpine

RUN apk add --no-cache bash git make unzip
COPY --from=composer /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
