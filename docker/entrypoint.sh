#!/usr/bin/env bash
set -euo pipefail

PORT_VALUE="${PORT:-80}"

sed -i "s/Listen 80/Listen ${PORT_VALUE}/g" /etc/apache2/ports.conf || true
sed -i "s/<VirtualHost \*:[0-9]\+>/<VirtualHost *:${PORT_VALUE}>/g" /etc/apache2/sites-available/000-default.conf || true

cd /var/www/html/web

mkdir -p \
    storage/framework/views \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/logs \
    storage/app/private/alokasi \
    storage/app/private/generated \
    storage/app/private/previews \
    storage/app/private/surat_tugas \
    storage/app/private/tmp \
    storage/app/public/uploads/geotag \
    storage/app/public/uploads/visum \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

if [ ! -L public/storage ]; then
    php artisan storage:link || true
fi

php artisan config:clear || true
php artisan view:clear || true

exec apache2-foreground
