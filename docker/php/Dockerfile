FROM php:8.4-cli-alpine

RUN apk add --no-cache git unzip icu-dev $PHPIZE_DEPS \
    && docker-php-ext-install intl opcache \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN mkdir -p /cache/tmp && chmod -R 777 /cache

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
