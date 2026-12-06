# ---- PHP-FPM (Laravel + Reverb) ----
FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
        git curl libzip-dev icu-dev oniguruma-dev libpng-dev libjpeg-turbo-dev \
        freetype-dev linux-headers $PHPIZE_DEPS nodejs npm sqlite-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql pdo_sqlite zip bcmath intl gd opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY backend/ ./

RUN composer install --no-interaction --optimize-autoloader --no-dev \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
