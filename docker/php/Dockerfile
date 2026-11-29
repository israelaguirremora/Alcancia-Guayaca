# Development image: PHP 8.4 FPM with the extensions Laravel and PostgreSQL need, plus Composer.
FROM docker.io/library/php:8.4-fpm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpq-dev \
        libicu-dev \
        libzip-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        intl \
        zip \
        bcmath \
        pcntl \
        opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=docker.io/library/composer:2 /usr/bin/composer /usr/local/bin/composer

# The container runs as the host UID/GID (keep-id), which has no home inside the image.
# Provide a world-writable HOME so Composer can keep its config and cache.
RUN mkdir -p /home/dev && chmod 1777 /home/dev
ENV HOME=/home/dev \
    COMPOSER_HOME=/home/dev/.composer \
    COMPOSER_CACHE_DIR=/home/dev/.cache/composer

# Pool config without user/group directives so FPM runs as the non-root container user.
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-dev.ini

WORKDIR /var/www/html
