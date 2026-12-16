# syntax=docker/dockerfile:1

# The image the laptop runs (see DEPLOYMENT.md). Local development uses lerd.

############################################
# base: PHP + nginx, plus what Sift needs
############################################
FROM serversideup/php:8.5-fpm-nginx-alpine AS base

USER root
# intl: text normalisation. postgresql16-client: backup:create and backup:verify
# call pg_dump and psql; keep it on the major version of the postgres service.
RUN install-php-extensions intl \
    && apk add --no-cache postgresql16-client

USER www-data
WORKDIR /var/www/html

############################################
# vendor: Composer dependencies + application code
############################################
FROM base AS vendor

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# No .env and no database exist at build time, but package discovery boots the app,
# which needs a key: a throwaway one that exists for this command only.
COPY --chown=www-data:www-data . .
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync \
        composer dump-autoload --no-dev --optimize --no-interaction

############################################
# assets: the Vite build (Node never reaches the runtime image)
############################################
FROM node:26-alpine AS assets
WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci --ignore-scripts

# The stylesheet scans views inside vendor/, so the PHP code comes along.
COPY --from=vendor /var/www/html ./
RUN npm run build

############################################
# production
############################################
FROM base AS production

# Lets a deploy remove only Sift's own replaced images.
LABEL app=sift

COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

# Healthy means Laravel boots, not only that nginx answers.
ENV HEALTHCHECK_PATH=/up
