# ─────────────────────────────────────────────
#  Stage 1 : base — extensions PHP + Composer
# ─────────────────────────────────────────────
FROM php:8.3-fpm-bookworm AS base

RUN apt-get update && apt-get install -y \
    bash curl git unzip \
    libpq-dev libzip-dev libonig-dev libicu-dev \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install \
    pdo pdo_pgsql pgsql \
    zip mbstring intl bcmath pcntl

COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader

# ─────────────────────────────────────────────
#  Stage 2 : development (Xdebug, hot reload)
# ─────────────────────────────────────────────
FROM base AS development

RUN pecl install xdebug && docker-php-ext-enable xdebug

COPY . .
RUN composer dump-autoload --optimize

COPY docker/php/php-dev.ini  /usr/local/etc/php/conf.d/custom.ini
COPY docker/php/www.conf     /usr/local/etc/php-fpm.d/www.conf
COPY docker/php/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/entrypoint.sh"]

# ─────────────────────────────────────────────
#  Stage 3 : production — Railway (nginx + php-fpm, HTTP sur $PORT)
#  Doit rester le DERNIER stage : Railway build le stage final.
# ─────────────────────────────────────────────
FROM base AS production

RUN apt-get update && apt-get install -y --no-install-recommends nginx gettext-base \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

COPY . .
RUN mkdir -p bootstrap/cache storage/framework/sessions storage/framework/views storage/framework/cache storage/logs \
    && composer install --no-dev --optimize-autoloader \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 bootstrap/cache storage

COPY docker/nginx/prod.conf.template /etc/nginx/templates/default.conf.template
COPY docker/php/entrypoint.prod.sh /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh

ENV PORT=8080
EXPOSE 8080
ENTRYPOINT ["/entrypoint.sh"]
