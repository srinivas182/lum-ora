# syntax=docker/dockerfile:1.7
# Lumora API + web portals (Laravel + Inertia React). Build context: repository root.

# ---------- 1. Front-end assets (Vite) ----------
FROM node:22-alpine AS assets
WORKDIR /repo
RUN corepack enable
COPY package.json pnpm-workspace.yaml pnpm-lock.yaml .npmrc ./
COPY packages ./packages
COPY apps/api/package.json apps/api/package.json
RUN pnpm install --frozen-lockfile --filter @lumora/api...
COPY apps/api ./apps/api
RUN pnpm --filter @lumora/api run build

# ---------- 2. PHP dependencies ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-reqs

# ---------- 3. Runtime ----------
FROM serversideup/php:8.3-fpm-nginx AS runtime
ENV PHP_OPCACHE_ENABLE=1 \
    SSL_MODE=off \
    LOG_OUTPUT_LEVEL=warn
USER root
RUN install-php-extensions intl bcmath
# Sprint 10B: ffmpeg/ffprobe check Make & show videos and voice notes (duration, a frame for the vision check, audio for transcription).
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg && rm -rf /var/lib/apt/lists/*
USER www-data
WORKDIR /var/www/html
COPY --chown=www-data:www-data apps/api ./
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /repo/apps/api/public/build ./public/build
RUN rm -f .env && php artisan package:discover --ansi
