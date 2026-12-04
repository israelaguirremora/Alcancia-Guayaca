# Production images for Alcancía Guayaca (multi-stage). Build context: the
# repository root. Built by `./prod build`, which passes VITE_APP_NAME.
#
#   --target app  php-fpm with the code, vendor/ and the built assets manifest
#   --target web  nginx serving only public/ (with the built assets)
#
# Versions match the development images (docker/php, docker/node,
# compose.dev.yaml), pinned to the exact releases they resolve to.

# --- php-base: PHP-FPM with only the extensions the app needs ---------------
FROM docker.io/library/php:8.4.28-fpm-trixie AS php-base

# Build pdo_pgsql and intl, keep only their runtime libraries, then remove
# the compilers (PHPIZE_DEPS) and headers so no build tooling ships.
RUN set -eux; \
    savedAptMark="$(apt-mark showmanual)"; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpq-dev libicu-dev; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql intl opcache; \
    apt-mark auto '.*' > /dev/null; \
    apt-mark manual $savedAptMark > /dev/null; \
    apt-mark auto $PHPIZE_DEPS > /dev/null; \
    find /usr/local -type f -executable -exec ldd '{}' ';' 2>/dev/null \
        | awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
        | sort -u \
        | xargs -r dpkg-query --search \
        | awk -F: '!/^diversion / { print $1 }' \
        | sort -u \
        | xargs -r apt-mark manual > /dev/null; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
    rm -rf /var/lib/apt/lists/* /usr/src/php.tar.xz; \
    php -m | grep -qx pdo_pgsql; \
    php -m | grep -qx intl

WORKDIR /var/www/html

# --- vendor: production dependencies only ---------------------------------
FROM php-base AS vendor

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends unzip; \
    rm -rf /var/lib/apt/lists/*

COPY --from=docker.io/library/composer:2.11.3 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_HOME=/tmp/composer \
    COMPOSER_ALLOW_SUPERUSER=1

COPY src/composer.json src/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
        --no-interaction --no-progress

COPY src/ ./
# The autoloader dump runs package:discover, which writes the no-dev package
# manifest to bootstrap/cache. No .env and no APP_KEY are needed for it.
RUN set -eux; \
    mkdir -p bootstrap/cache storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs; \
    composer dump-autoload --no-dev --optimize --no-interaction; \
    composer check-platform-reqs --no-dev --no-interaction

# --- frontend: Vite build (the Wayfinder plugin runs artisan) --------------
FROM php-base AS frontend

COPY --from=docker.io/library/node:26.13.1-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=docker.io/library/node:26.13.1-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
# Node needs libatomic, which php-base no longer has (compilers removed).
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libatomic1; \
    rm -rf /var/lib/apt/lists/*; \
    ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm; \
    ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx; \
    node --version

# .npmrc sets ignore-scripts=true; npm ci honours it.
COPY src/package.json src/package-lock.json src/.npmrc ./
RUN npm ci --no-audit --no-fund

COPY --from=vendor /var/www/html ./

# Not a secret: only the app name shown in the browser tab.
ARG VITE_APP_NAME="Alcancía Guayaca"
RUN VITE_APP_NAME="$VITE_APP_NAME" npm run build \
    && test -f public/build/manifest.json

# --- app-files: the code that ships in the app image -----------------------
FROM vendor AS app-files
RUN rm -rf resources/js resources/css node_modules package.json package-lock.json \
        .npmrc vite.config.ts tsconfig.json
COPY --from=frontend /var/www/html/public/build ./public/build

# --- app: final PHP-FPM image ---------------------------------------------
FROM php-base AS app

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-prod.ini"
COPY docker/prod/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY --chmod=755 docker/prod/app-entrypoint.sh /usr/local/bin/app-entrypoint

# Code owned by root (read-only for the workers); only storage/ and
# bootstrap/cache are writable by www-data. storage/ becomes a named volume,
# initialised from this content on first use.
COPY --from=app-files /var/www/html /var/www/html
# (The base image makes /var/www/html world-writable; undo that.)
RUN set -eux; \
    chown root:root /var/www/html; \
    chmod 755 /var/www/html; \
    chown -R www-data:www-data storage bootstrap/cache; \
    chmod -R u+rwX,g+rwX,o-rwx storage bootstrap/cache

# www-data's home (/var/www) is not writable; tinker (psysh) needs a config dir.
ENV HOME=/tmp
USER www-data
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# --- web: nginx serving public/ only --------------------------------------
FROM docker.io/library/nginx:1.30.8-alpine AS web

COPY docker/prod/nginx.conf /etc/nginx/nginx.conf
COPY docker/prod/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app-files /var/www/html/public /var/www/html/public
# PHP is never served from here: nginx only forwards /index.php to the app.
RUN rm /var/www/html/public/index.php

USER nginx
EXPOSE 8080
# Plain nginx, without the image's entrypoint scripts (they expect root).
ENTRYPOINT []
CMD ["nginx", "-g", "daemon off;"]
