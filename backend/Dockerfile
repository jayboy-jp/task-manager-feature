# syntax=docker/dockerfile:1
#
# PHP API image. The build context is the REPOSITORY ROOT (docker/php/* lives
# outside backend/), so every COPY path below is relative to the root:
#
#   docker build -f backend/Dockerfile --target dev  -t tm-api:dev .
#   docker build -f backend/Dockerfile --target prod -t tm-api:prod .
#
# Stages: base -> dev (tooling image, code is bind-mounted), vendor (production
# dependencies only), prod (php-fpm with the code baked in, runs as non-root).

# ---------------------------------------------------------------------------
# base: CLI PHP with the extensions the API needs and Composer
# ---------------------------------------------------------------------------
FROM php:8.3-cli-alpine AS base

# pdo_mysql is not part of the official image. sodium, mbstring and Argon2id
# are already compiled in. unzip/git let Composer install dist archives.
# hadolint ignore=DL3018
RUN apk add --no-cache unzip git \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql \
    && echo "date.timezone=UTC" > /usr/local/etc/php/conf.d/zz-timezone.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

# ---------------------------------------------------------------------------
# dev: no source copied, the repository's backend/ is mounted at /app
# ---------------------------------------------------------------------------
FROM base AS dev
WORKDIR /app

# ---------------------------------------------------------------------------
# vendor: production dependencies, cached as long as composer.lock is unchanged
# ---------------------------------------------------------------------------
FROM base AS vendor
WORKDIR /build
COPY backend/composer.json backend/composer.lock ./
# --no-scripts: the application source is not here yet. The autoloader is
# regenerated in the prod stage once src/ exists.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# ---------------------------------------------------------------------------
# prod: PHP-FPM, non-root, opcache on, code baked in
# ---------------------------------------------------------------------------
FROM php:8.3-fpm-alpine AS prod

RUN docker-php-ext-install -j"$(nproc)" pdo_mysql opcache \
    && addgroup -g 1000 -S app \
    && adduser -u 1000 -S -G app -h /var/www/html app

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY --from=vendor --chown=app:app /build/vendor ./vendor
COPY --chown=app:app backend/composer.json backend/composer.lock ./
COPY --chown=app:app backend/bin ./bin
COPY --chown=app:app backend/config ./config
COPY --chown=app:app backend/migrations ./migrations
COPY --chown=app:app backend/public ./public
COPY --chown=app:app backend/src ./src

# The compiled container goes to var/cache (production); /tmp holds the
# readiness marker the healthcheck looks at.
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && rm /usr/bin/composer \
    && mkdir -p var/cache/container \
    && chown -R app:app var

# hadolint ignore=DL3066
USER app
EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
