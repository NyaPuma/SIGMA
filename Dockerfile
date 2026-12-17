###############################################
# Stage 1 - Frontend (Vite)
###############################################

FROM node:22.19-alpine3.22 AS frontend

WORKDIR /app

COPY package*.json ./

RUN npm ci

COPY . .

RUN npm run build


###############################################
# Stage 2 - PHP runtime extensions
###############################################

FROM dunglas/frankenphp:1.14.1-php8.6 AS php-extensions

RUN install-php-extensions \
        bcmath \
        gd \
        intl \
        mbstring \
        pcntl \
        opcache \
        pdo_mysql \
        pdo_sqlite \
        zip

# The PHP 8.6 image ships no pecl, and install-php-extensions can only bootstrap
# PEAR/PECL from pear.php.net, so phpredis is compiled from source instead.
# phpredis 6.3.0 does not compile on PHP 8.6 (removed zval_dtor,
# ZEND_WRONG_PARAM_COUNT); 6.4.0RC3 is the first release that does.
# Move to 6.4.0 stable once published.
ARG PHPREDIS_VERSION=6.4.0RC3
RUN set -eux \
    && curl -fsSL "https://github.com/phpredis/phpredis/archive/refs/tags/${PHPREDIS_VERSION}.tar.gz" -o /tmp/phpredis.tar.gz \
    && mkdir -p /tmp/phpredis \
    && tar -xzf /tmp/phpredis.tar.gz -C /tmp/phpredis --strip-components=1 \
    && cd /tmp/phpredis \
    && phpize \
    && ./configure --with-php-config="$(command -v php-config)" \
    && make -j"$(nproc)" \
    && make install \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/phpredis /tmp/phpredis.tar.gz \
    && php -m | grep -qx redis


###############################################
# Stage 3 - Composer
###############################################

FROM php-extensions AS vendor

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --optimize-autoloader \
    --no-interaction \
    --no-scripts

COPY . .

RUN composer dump-autoload \
    --optimize \
    --classmap-authoritative \
    --no-interaction \
    --no-scripts


###############################################
# Stage 4 - Production (FrankenPHP)
###############################################

FROM php-extensions AS production

# The upstream FrankenPHP image ships Debian build tooling and Linux kernel
# headers that a runtime container never needs, and it can lag behind Debian
# security updates. Upgrading the runtime packages and dropping the build-only
# ones (kernel headers, compilers, binutils) removes thousands of findings that
# belong to the host kernel or to build tooling - verified by scanning the
# hardened base image (4488 -> 388 findings, PHP and FrankenPHP still run).
# Host-kernel CVEs are handled by the host operating-system updates.
#
# Keep this package-refresh step in its own stage: CI disables the cache for
# `production` so `apt-get update/upgrade` runs against current security
# repositories on every published/scanned image, without rebuilding extensions.
#
# Perl is dropped too: nothing at runtime executes it (the entrypoint is sh +
# php, and neither PHP nor FrankenPHP links libperl), but perl-base is
# Essential and debconf - required by libpam-runtime via util-linux - depends
# on it, so apt cannot purge it cleanly. Purging mailcap (the last
# non-essential dependent) and autoremoving leaves perl-base for dpkg to
# force-purge. This clears CVE-2026-151128/151129 (Module::Load) in perl
# 5.40.1-6+deb13u1, for which Debian has published no fixed version yet.
RUN apt-get update \
    && apt-get upgrade -y \
    && apt-get purge -y gcc g++ cpp binutils libc6-dev linux-libc-dev make autoconf automake mailcap \
    && apt-get autoremove -y \
    && dpkg --purge --force-remove-essential --force-depends perl-base perl perl-modules-5.40 libperl5.40 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Fail the image build if a Perl interpreter ever returns to the production
# runtime (see the package purge above).
RUN ! command -v perl >/dev/null 2>&1

LABEL org.opencontainers.image.title="Sistema Integrado de Gestão de Manutenção"
LABEL org.opencontainers.image.description="Laravel 13 maintenance management platform"
LABEL org.opencontainers.image.authors="André Moreira"
LABEL org.opencontainers.image.vendor="CESAE Digital"
LABEL org.opencontainers.image.licenses="MIT"

WORKDIR /app

ENV APP_ENV=production
ENV APP_DEBUG=false
ENV LOG_CHANNEL=stderr
ENV LOG_LEVEL=warning
ENV PHP_OPCACHE_ENABLE=1
# Session, cache and queue move to Redis in production for maximum throughput.
# Set the connection details via the local Docker environment file (`.env.docker.runtime`).
ENV SESSION_DRIVER=redis
ENV CACHE_STORE=redis
ENV QUEUE_CONNECTION=redis
ENV REDIS_CLIENT=phpredis

COPY --from=vendor /app ./

COPY --from=frontend /app/public/build ./public/build

COPY Caddyfile /etc/caddy/Caddyfile

# Tuned OPcache + Laravel caches for production.
COPY infra/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache-production.ini
COPY infra/entrypoint.sh /usr/local/bin/octane-entrypoint
RUN chmod +x /usr/local/bin/octane-entrypoint

# Inference: Laravel config/route/view/map caches are generated at runtime by the
# Octane entrypoint (below) so they reflect the container's environment.

RUN mkdir -p \
    storage/framework/cache \
    storage/framework/views \
    storage/framework/sessions \
    storage/app/public \
    storage/logs \
    bootstrap/cache \
    && php artisan storage:link

RUN chown -R www-data:www-data \
    storage \
    bootstrap/cache

USER www-data

EXPOSE 80

HEALTHCHECK \
    --interval=30s \
    --timeout=5s \
    --start-period=20s \
    --retries=3 \
CMD curl -fsS -o /dev/null http://127.0.0.1/ || exit 1

# Run Laravel Octane in FrankenPHP worker mode (public/frankenphp-worker.php is shipped
# with the image so the www-data user never needs write access to the root-owned public/).
# --admin-port=2019 is required: with --port=80 Octane's default would compute a negative admin port.
# The entrypoint first generates Laravel caches (config/route/view/event) for the running env.
ENTRYPOINT ["/usr/local/bin/octane-entrypoint"]
CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=80", "--admin-port=2019", "--caddyfile=/etc/caddy/Caddyfile"]
