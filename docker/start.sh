#!/bin/sh
# Container entrypoint: prepare Laravel, then run the queue worker and the web server.
set -e
cd /app

# Uploaded files live on the Railway volume mounted at storage/app/private.
mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Queue worker in the background; restart it if it ever exits.
(
  while true; do
    php artisan queue:work --sleep=1 --tries=1 --timeout=600 --max-time=3600 || true
    sleep 2
  done
) &

exec frankenphp php-server --root public --listen ":${PORT:-8080}"
