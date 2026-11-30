#!/bin/sh
set -e

cd /var/www/html

mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

# Without APP_KEY in .env, generate one once and keep it in the storage volume so
# sessions and encrypted data survive container rebuilds. app and scheduler share it.
KEY_FILE=storage/app/.app_key
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s "$KEY_FILE" ]; then
        NEW_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
        # noclobber: if the other container created the file first, keep theirs.
        ( set -C; printf '%s' "$NEW_KEY" > "$KEY_FILE" ) 2>/dev/null || true
    fi
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        [ -s "$KEY_FILE" ] && break
        sleep 1
    done
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
    echo "APP_KEY dibaca dari $KEY_FILE"
fi

if [ "$(id -u)" = "0" ]; then
    # storage is a named volume; it starts out owned by root.
    chown -R www-data:www-data storage bootstrap/cache
    chmod 600 "$KEY_FILE" 2>/dev/null || true
    RUN_AS="su-exec www-data"
else
    RUN_AS=""
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    $RUN_AS php artisan migrate --force
    $RUN_AS php artisan admin:bootstrap
fi

$RUN_AS php artisan config:cache
$RUN_AS php artisan route:cache
$RUN_AS php artisan view:cache

# php-fpm keeps a root master and drops workers to www-data itself.
if [ "$1" = "php-fpm" ]; then
    exec "$@"
fi

exec $RUN_AS "$@"
