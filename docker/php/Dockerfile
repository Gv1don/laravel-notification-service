FROM php:8.2-fpm

RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpq-dev \
    libzip-dev \
    zip \
    unzip \
    && docker-php-ext-install pdo pdo_pgsql pgsql zip bcmath sockets \
    && pecl install redis && docker-php-ext-enable redis

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY composer.json /var/www/composer.json

ENV COMPOSER_NO_AUDIT=1

RUN composer install --no-scripts --no-autoloader --no-interaction || true

COPY . /var/www

RUN composer install --no-interaction --optimize-autoloader

RUN php artisan key:generate || true

RUN chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache || true

COPY docker/php/entrypoint.sh /usr/local/bin/docker-entrypoint
RUN chmod +x /usr/local/bin/docker-entrypoint

ENTRYPOINT ["docker-entrypoint"]
CMD ["php-fpm"]
