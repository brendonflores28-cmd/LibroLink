#!/bin/sh
set -e
cd /var/www
# Cache config and routes for speed, then apply new migrations (never migrate:fresh).
php artisan config:cache
php artisan route:cache
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force
fi
exec "$@"
