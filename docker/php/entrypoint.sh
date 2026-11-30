#!/bin/sh
set -e

cd /var/www/html

if [ "$(id -u)" = "0" ]; then
    # storage is a named volume; it starts out owned by root.
    mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
    chown -R www-data:www-data storage bootstrap/cache
    RUN_AS="su-exec www-data"
else
    RUN_AS=""
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    $RUN_AS php artisan migrate --force
fi

$RUN_AS php artisan config:cache
$RUN_AS php artisan route:cache
$RUN_AS php artisan view:cache

# php-fpm keeps a root master and drops workers to www-data itself.
if [ "$1" = "php-fpm" ]; then
    exec "$@"
fi

exec $RUN_AS "$@"
