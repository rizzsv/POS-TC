# Multi-stage Production/Staging Dockerfile POS(TC) (Paket 2)
# - Tanpa dev dependencies pada image final.
# - Tanpa build tools & composer binary pada image final.
# - Berjalan sebagai non-root (www-data).
# - Tidak ada secret pada image atau layer.

FROM php:8.4-fpm-bookworm AS php-base
WORKDIR /var/www/html

RUN apt-get update && apt-get install -y --no-install-recommends \
    libicu72 \
    libpq5 \
    libzip4 \
    libonig5 \
    libcurl4 \
    libfreetype6 \
    libjpeg62-turbo \
    libpng16-16 \
    libicu-dev \
    libpq-dev \
    libzip-dev \
    libonig-dev \
    libcurl4-openssl-dev \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        curl \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove \
        $PHPIZE_DEPS \
        libicu-dev \
        libpq-dev \
        libzip-dev \
        libonig-dev \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
    && rm -rf /var/lib/apt/lists/*

# Composer berjalan pada php-base yang sama sehingga seluruh platform req (termasuk ext-gd)
# terverifikasi terhadap runtime PHP 8.4 target tanpa --ignore-platform-req.
FROM php-base AS composer-deps
WORKDIR /app
RUN apt-get update && apt-get install -y --no-install-recommends unzip git && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

FROM node:22-bookworm-slim AS frontend-assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources/ ./resources/
COPY public/ ./public/
COPY vite.config.ts tsconfig.json ./
RUN npm run build

FROM php-base AS runtime
WORKDIR /var/www/html

COPY docker/production/php/php.ini /usr/local/etc/php/conf.d/99-pos-production.ini
COPY docker/production/php/www.conf /usr/local/etc/php-fpm.d/zz-pos-www.conf

COPY --chown=www-data:www-data artisan composer.json composer.lock ./
COPY --chown=www-data:www-data app/ ./app/
COPY --chown=www-data:www-data bootstrap/ ./bootstrap/
COPY --chown=www-data:www-data config/ ./config/
COPY --chown=www-data:www-data database/migrations/ ./database/migrations/
COPY --chown=www-data:www-data database/seeders/DatabaseSeeder.php ./database/seeders/DatabaseSeeder.php
COPY --chown=www-data:www-data public/ ./public/
COPY --chown=www-data:www-data resources/ ./resources/
COPY --chown=www-data:www-data routes/ ./routes/
COPY --from=composer-deps --chown=www-data:www-data /app/vendor /var/www/html/vendor
COPY --from=frontend-assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

RUN rm -f bootstrap/cache/*.php \
    && mkdir -p storage/app/private/exports storage/app/private/imports storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 750 storage bootstrap/cache

USER www-data

EXPOSE 9000
CMD ["php-fpm"]

# Stage Nginx: membawa aset public/build hasil kompilasi frontend-assets sehingga
# tidak bergantung pada keberadaan ./public/build di host VM.
FROM nginx:alpine AS web
COPY docker/production/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public/ /var/www/html/public/
COPY --from=frontend-assets /app/public/build /var/www/html/public/build
