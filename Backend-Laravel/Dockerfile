# LibroLink API: PHP-FPM. Build from the Backend-Laravel folder.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize

FROM php:8.3-fpm-alpine
RUN apk add --no-cache icu-libs libzip && \
    apk add --no-cache --virtual .build icu-dev libzip-dev $PHPIZE_DEPS && \
    docker-php-ext-install pdo_mysql intl zip opcache bcmath && \
    apk del .build
COPY deploy/php.ini /usr/local/etc/php/conf.d/librolink.ini
WORKDIR /var/www
COPY --from=vendor /app /var/www
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh
USER www-data
ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]
