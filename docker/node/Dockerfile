# Development image for Vite: Node.js 26 (Active LTS) on top of the app image.
# The React starter kit's Wayfinder Vite plugin runs `php artisan wayfinder:generate`,
# so this container also needs PHP with the same extensions as `app`.
# Build `app` first (./dev up does it).
FROM localhost/alcancia-guayaca-app:dev

COPY --from=docker.io/library/node:26-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=docker.io/library/node:26-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# HOME is inherited from the app image (/home/dev, world-writable).
ENV npm_config_cache=/home/dev/.npm

STOPSIGNAL SIGTERM
WORKDIR /var/www/html
