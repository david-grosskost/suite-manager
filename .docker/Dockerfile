# syntax=docker/dockerfile:1
# Image of the suite-manager: FrankenPHP (Caddy and PHP in one process) serves
# public/ over plain HTTP; Traefik (reverse-proxy project) adds HTTPS in front.
#
# Stages:
#   base  PHP and the extensions Laravel needs
#   dev   base + Composer and Node.js; the code is bind-mounted (compose.local.yaml)
# The production stage (code and assets built in) comes with the deployment.

FROM dunglas/frankenphp:1.14-php8.4-trixie AS base

# install-php-extensions ships with the FrankenPHP image.
RUN install-php-extensions bcmath intl opcache pcntl pdo_mysql zip

# HTTP only, on port 80: no certificate inside the container.
ENV SERVER_NAME=:80

WORKDIR /app

FROM base AS dev

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# Composer, and Node.js for Vite: everything runs in this image, nothing is
# installed on the machine. Node.js also runs here (not in a node image) because
# the Wayfinder Vite plugin calls php artisan to generate the typed routes.
COPY --from=composer:2.9 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:24-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
  && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Caches outside the bind-mounted project.
ENV COMPOSER_HOME=/tmp/composer \
    npm_config_cache=/tmp/npm
