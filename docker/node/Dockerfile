# Development image for Vite: Node.js 26 (Active LTS).
FROM docker.io/library/node:26-bookworm-slim

# The container runs as the host UID/GID (keep-id), which has no home inside the image.
# Provide a world-writable HOME so npm can keep its config and cache.
RUN mkdir -p /home/dev && chmod 1777 /home/dev
ENV HOME=/home/dev \
    npm_config_cache=/home/dev/.npm

WORKDIR /var/www/html
