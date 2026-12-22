# syntax=docker/dockerfile:1
# Image de l'application : FC-lumiere-et-matiere-app (Symfony 7.4, PHP 8.4, Apache)

# --- 1. Dépendances PHP (sans outils de développement) ---
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist \
 && rm -rf /root/.composer /tmp/*

# --- 2. Application ---
FROM php:8.4-apache AS app
LABEL fr.fclumiere=app

RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libavif-dev libzip-dev curl \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd exif bcmath opcache zip \
 && a2enmod rewrite headers \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=vendor /usr/bin/composer /usr/local/bin/composer
COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-fc.ini
COPY docker/app/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/app/entrypoint.sh /usr/local/bin/fc-entrypoint
RUN chmod +x /usr/local/bin/fc-entrypoint

ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .

# Autoload optimisé, assets compilés (AssetMapper). Aucune variable secrète n'est nécessaire à cette étape.
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
 && APP_SECRET=build DATABASE_URL="mysql://x:x@db:3306/x?serverVersion=11.8.0-MariaDB" \
    php bin/console importmap:install --no-interaction \
 && APP_SECRET=build DATABASE_URL="mysql://x:x@db:3306/x?serverVersion=11.8.0-MariaDB" \
    php bin/console asset-map:compile --no-interaction \
 && rm -f /usr/local/bin/composer \
 && mkdir -p var/cache var/log public/uploads .deploiement \
 && chown -R www-data:www-data var public/uploads .deploiement

VOLUME ["/var/www/html/public/uploads", "/var/www/html/var/log"]
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
  CMD curl -fsS -o /dev/null http://127.0.0.1/ || exit 1

ENTRYPOINT ["fc-entrypoint"]
CMD ["apache2-foreground"]
