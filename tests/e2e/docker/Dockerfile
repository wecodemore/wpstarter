ARG PHP_VERSION=8.4

FROM wordpress:cli-php${PHP_VERSION}

USER root

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_CACHE_DIR=/composer-cache \
    COMPOSER_NO_INTERACTION=1 \
    WP_CLI_ALLOW_ROOT=1

# Replace mysqlcheck binary to skip certificate check, which fails with the self-signed cert
RUN printf '#!/bin/sh\nshift\nexec mariadb-check --no-defaults --skip-ssl-verify-server-cert "$@"\n' \
        > /usr/local/bin/mysqlcheck \
    && chmod +x /usr/local/bin/mysqlcheck

RUN apk add --no-cache git mariadb-connector-c \
    && git config --system --add safe.directory '*'

RUN mkdir /phpunit \
    && composer require --working-dir=/phpunit --no-cache \
        phpunit/phpunit:^11.5 symfony/process:^7.4 symfony/http-client:^7.4

WORKDIR /e2e

ENTRYPOINT ["/phpunit/vendor/bin/phpunit"]
