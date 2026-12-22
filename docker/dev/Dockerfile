# Local development only. Production installs natively (see docs/DEPLOYMENT.md).
FROM node:22-bookworm-slim AS node

FROM php:8.4-cli-bookworm

COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions bcmath exif gd intl opcache pcntl pdo_mysql zip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

RUN printf 'memory_limit=512M\nupload_max_filesize=20M\npost_max_size=25M\n' > /usr/local/etc/php/conf.d/dev.ini

WORKDIR /var/www/html
