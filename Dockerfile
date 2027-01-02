# One image for all processes of Laradar: the web process, and with other commands the drainer and the notifier.
# Both x86_64 and arm64 are built from this file, so nothing in it may name a processor.

ARG COMPOSER_IMAGE=composer:2.11.4
ARG NODE_IMAGE=node:26.15.1-trixie-slim
ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1.14.3-php8.4.29-trixie

FROM ${COMPOSER_IMAGE} AS packages
WORKDIR /app
COPY composer.json composer.lock ./
# This image's PHP lacks our extensions and may have another version. The last stage checks both.
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM ${NODE_IMAGE} AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources/ resources/
COPY public/ public/
RUN npm run build

FROM ${FRANKENPHP_IMAGE}
RUN install-php-extensions intl pcntl pdo_pgsql opcache \
    && cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
# Read by the web process and by every command.
COPY docker-php.ini /usr/local/etc/php/conf.d/zz-laradar.ini
COPY Caddyfile /etc/frankenphp/Caddyfile
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh

WORKDIR /app
COPY . .
COPY --from=packages /app/vendor/ vendor/
COPY --from=frontend /app/public/build/ public/build/
COPY --from=packages /usr/bin/composer /tmp/composer

# One user for all processes and for every command that is typed. It may write to these directories and nowhere else. A new
# volume takes over the owner of the directory it covers, so the spool has to exist here. FrankenPHP keeps certificates and
# its own state in the two outside /app.
RUN php /tmp/composer check-platform-reqs --no-dev \
    && rm /tmp/composer \
    && mkdir -p storage/app storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs storage/spool /data/caddy /config/caddy \
    && php artisan package:discover \
    && chown -R 1000:1000 storage bootstrap/cache /data/caddy /config/caddy
USER 1000:1000

# The base image brings a check that needs its admin interface, which is off, and that the drainer could never pass.
# compose.yaml has one for the web process.
HEALTHCHECK NONE

# The base image has every one of these labels, and would otherwise describe itself. The release workflow gives the version,
# the commit and the time.
ARG LARADAR_VERSION=local
LABEL org.opencontainers.image.title="Laradar" \
    org.opencontainers.image.description="Self-hosted monitoring for Laravel applications." \
    org.opencontainers.image.licenses="AGPL-3.0-only" \
    org.opencontainers.image.source="https://github.com/laradarapp/laradar" \
    org.opencontainers.image.url="https://github.com/laradarapp/laradar" \
    org.opencontainers.image.vendor="Laradar" \
    org.opencontainers.image.version="${LARADAR_VERSION}" \
    org.opencontainers.image.revision="" \
    org.opencontainers.image.created=""

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
