# syntax=docker.arvancloud.ir/docker/dockerfile:1

ARG DOCKER_REGISTRY=
ARG USE_MIRRORS=false

FROM ${DOCKER_REGISTRY}composer:latest AS composer-bin

FROM docker.arvancloud.ir/alpine:latest AS php-base

ENV TERM=xterm-color
ENV PHP_INI_DIR=/etc/php84

ARG USE_MIRRORS
COPY --from=composer-bin /usr/bin/composer /usr/bin/

# RUN sed -i 's/dl-cdn.alpinelinux.org/mirror.arvancloud.ir/g' /etc/apk/repositories

# RUN cp /etc/apk/repositories /etc/apk/repositories.bak \
#    && ALPINE_VERSION=$(cat /etc/alpine-release | cut -d'.' -f1-2) \
#    && echo "https://linux-mirror.liara.ir/repository/alpine/v${ALPINE_VERSION}/main" > /etc/apk/repositories \
#    && echo "https://linux-mirror.liara.ir/repository/alpine/v${ALPINE_VERSION}/community" >> /etc/apk/repositories


# RUN sed -i 's|https://dl-cdn.alpinelinux.org/alpine|https://hub.megan.ir/alpine|g' /etc/apk/repositories
#     && apk update

RUN set -x ; \
    addgroup -g 82 -S www-data ; \
    adduser -u 82 -D -S -G www-data www-data

RUN apk update && apk add --no-cache \
    curl git unzip less tzdata \
    nodejs npm \
    fontconfig \
    ttf-dejavu \
    ttf-liberation \
    libpng \
    libjpeg-turbo \
    freetype \
    php84 \
    php84-fpm \
    php84-gd \
    php84-gmp \
    php84-zip \
    php84-bcmath \
    php84-exif \
    php84-intl \
    php84-sockets \
    php84-mysqli \
    php84-pgsql \
    php84-pdo \
    php84-pdo_mysql \
    php84-pdo_pgsql \
    php84-sqlite3 \
    php84-pdo_sqlite \
    sqlite \
    php84-opcache \
    php84-soap \
    php84-pecl-redis \
    php84-pecl-apcu \
    php84-pecl-mongodb \
    php84-curl \
    php84-dom \
    php84-xml \
    php84-mbstring \
    php84-fileinfo \
    php84-phar \
    php84-iconv \
    php84-tokenizer \
    php84-ctype \
    php84-session \
    php84-xmlwriter \
    php84-xmlreader \
    php84-pcntl \
    php84-posix \
    && ln -sf /usr/bin/php84 /usr/bin/php


ARG ENVIRONMENT=prod
COPY docker-php-${ENVIRONMENT}.ini /etc/php84/conf.d/zz-settings.ini
COPY docker-fpm-${ENVIRONMENT}.conf /etc/php84/php-fpm.d/zz-docker.conf

WORKDIR /var/www/html

CMD [ "php-fpm84", "-F" ]

FROM php-base AS composer

ARG COMPOSER_MIRROR=

COPY composer.json composer.lock ./

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY . .

RUN composer dump-autoload --optimize --no-dev

FROM composer AS npm-install

ARG NPM_REGISTRY=

RUN npm install -g pnpm@10 \
    && if [ -n "$NPM_REGISTRY" ]; then pnpm config set registry "$NPM_REGISTRY"; fi \
    && pnpm install --frozen-lockfile

FROM npm-install AS npm-build

ARG VITE_APP_NAME
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT
ARG VITE_REVERB_SCHEME

ENV VITE_APP_NAME=$VITE_APP_NAME
ENV VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY
ENV VITE_REVERB_HOST=$VITE_REVERB_HOST
ENV VITE_REVERB_PORT=$VITE_REVERB_PORT
ENV VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME

RUN pnpm run build

FROM php-base AS runtime

ARG GIT_SHA=prod
LABEL org.opencontainers.image.revision="${GIT_SHA}"

COPY --from=npm-build --chown=www-data:www-data /var/www/html /var/www/html

RUN mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

USER root

CMD [ "php-fpm84", "-F" ]
