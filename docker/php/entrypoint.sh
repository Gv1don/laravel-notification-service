#!/bin/bash
set -e

if [ -f /var/www/artisan ]; then
    if [ ! -f /var/www/vendor/autoload.php ]; then
        echo "Installing composer dependencies..."
        cd /var/www && composer install --no-interaction --optimize-autoloader
    fi

    echo "Setting storage permissions..."
    chmod -R 775 /var/www/storage /var/www/bootstrap/cache 2>/dev/null || true
    chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache 2>/dev/null || true

    if [ ! -f /var/www/.env ] && [ -f /var/www/.env.example ]; then
        cp /var/www/.env.example /var/www/.env
    fi
fi

exec "$@"
