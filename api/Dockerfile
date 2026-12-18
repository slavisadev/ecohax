# EcoQuest API: Symfony 8.2 on PHP 8.6, served by FrankenPHP (Caddy) on :8080.
FROM dunglas/frankenphp:1-php8.6-alpine AS base

RUN install-php-extensions pdo_pgsql gd exif intl opcache zip \
 && apk add --no-cache tzdata
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV APP_ENV=prod \
    SERVER_NAME=":8080" \
    COMPOSER_ALLOW_SUPERUSER=1
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-ecoquest.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
WORKDIR /app

FROM base AS prod
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress
COPY . .
RUN composer dump-autoload --classmap-authoritative --no-dev \
 && APP_SECRET=build composer run-script --no-dev post-install-cmd \
 && mkdir -p var /config/caddy /data/caddy && chown -R 999:988 var /config/caddy /data/caddy
USER 999:988
EXPOSE 8080
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

# PHPUnit needs mbstring, which the app itself gets from a polyfill. Build with `--target test`
# and run the tests with the source mounted at /app (see PROGRESS.md).
FROM base AS test
RUN install-php-extensions mbstring
