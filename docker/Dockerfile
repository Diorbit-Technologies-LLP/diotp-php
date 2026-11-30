# A PHP CLI image with pcov and Composer, for running the checks locally:
#   docker build -t diotp-php-dev --build-arg PHP_VERSION=8.3 docker
#   docker run --rm -v "$PWD":/app -w /app diotp-php-dev composer update
#   docker run --rm -v "$PWD":/app -w /app diotp-php-dev composer test:coverage
ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-cli
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && pecl install pcov \
    && docker-php-ext-enable pcov
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
