#!/bin/sh
# Production entrypoint (Railway).
#   no argument  → web : migrations + nginx + php-fpm on $PORT
#   "scheduler"  → Laravel scheduler (reminders WhatsApp/SMS)
set -e

cd /var/www/html

mkdir -p \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/logs \
    storage/app/public/uploads/members \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

php artisan config:cache
php artisan route:cache
php artisan lighthouse:cache || true

if [ "$1" = "scheduler" ]; then
    exec php artisan schedule:work
fi

php artisan storage:link --force || true
php artisan migrate --force

export PORT="${PORT:-8080}"
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/conf.d/default.conf

php-fpm -D
exec nginx -g 'daemon off;'
