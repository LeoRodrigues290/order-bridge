FROM dunglas/frankenphp:1-php8.4-alpine

RUN apk add --no-cache nodejs npm
RUN install-php-extensions pdo_mysql pcntl zip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
