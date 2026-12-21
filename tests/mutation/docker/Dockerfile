ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-cli

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install mysqli \
    && pecl install pcov \
    && docker-php-ext-enable pcov

# Same settings used in the GitHub workflow
RUN printf '%s\n' \
        'zend.assertions=1' \
        'error_reporting=-1' \
        'display_errors=On' \
        'display_startup_errors=On' \
        'memory_limit=-1' \
        > /usr/local/etc/php/conf.d/wpstarter-mutation.ini

ENV COMPOSER_CACHE_DIR=/composer-cache \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_ROOT_VERSION=4.x-dev

COPY entrypoint.sh /usr/local/bin/run-mutation-tests

WORKDIR /app

ENTRYPOINT ["/usr/local/bin/run-mutation-tests"]
