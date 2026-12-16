# syntax=docker/dockerfile:1
# Image of the suite-manager: FrankenPHP (Caddy and PHP in one process) serves
# public/ over plain HTTP; Traefik (reverse-proxy project) adds HTTPS in front.
#
# Stages:
#   base        PHP and the extensions Laravel needs
#   dev         base + Composer and Node.js; the code is bind-mounted (compose.local.yaml)
#   build       dev + the code: production dependencies, assets (Vite)
#   production  base + the result of build, run without root (compose.production.yaml)

FROM dunglas/frankenphp:1.14-php8.4-trixie AS base

# install-php-extensions ships with the FrankenPHP image.
RUN install-php-extensions bcmath intl opcache pcntl pdo_mysql zip

# Debian security updates, including those not yet in the FrankenPHP base
# image (fixed by Debian after its last rebuild), as in the SuiteCRM images.
# make app@update sets SECURITY_REFRESH to the day's date: this layer is then
# rebuilt once a day at most, never taken from an older cache.
ARG SECURITY_REFRESH=
RUN echo "Mises à jour de sécurité : ${SECURITY_REFRESH:-cache local}" \
  && apt-get update \
  && apt-get upgrade -y \
  && rm -rf /var/lib/apt/lists/*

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

FROM dev AS build

# Dependencies first: these layers are kept as long as the lock files do not change.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-fund

# What .dockerignore leaves: no .env, no secret, no local file.
COPY . .
# node_modules is only needed to build the assets. public/storage serves the
# logos kept in storage/app/public (storage:link, with a relative path).
RUN composer dump-autoload --no-dev --optimize \
  && npm run build \
  && rm -rf node_modules \
  && ln -s ../storage/app/public public/storage

FROM base AS production

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY .docker/production.ini "$PHP_INI_DIR/conf.d/zz-production.ini"
COPY .docker/entrypoint.sh /usr/local/bin/entrypoint

COPY --from=build /app /app

# Runs without root. The code stays read-only: Laravel writes only there, and
# Caddy (and tinker) in /data and /config.
RUN chmod 755 /usr/local/bin/entrypoint \
  && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data

ENTRYPOINT ["entrypoint"]
# The FrankenPHP image's own command, dropped when ENTRYPOINT changes.
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
