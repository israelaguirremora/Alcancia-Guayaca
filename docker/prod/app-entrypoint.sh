#!/bin/sh
# Entrypoint of the production app image. When starting PHP-FPM, build the
# Laravel caches first: the environment (env_file) is only known at run
# time, so they cannot be built into the image. Migrations are NEVER run
# here; `./prod deploy` runs them after a backup.
set -eu

cd /var/www/html

if [ "${1:-}" = "php-fpm" ]; then
    if [ -z "${APP_KEY:-}" ]; then
        echo "app-entrypoint: APP_KEY está vacío. Genera una con './prod keygen' y ponla en .env.prod." >&2
        exit 1
    fi

    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
fi

exec "$@"
