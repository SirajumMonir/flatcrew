#!/usr/bin/env sh
set -e

PORT="${PORT:-8000}"
export SESSION_DRIVER="${SESSION_DRIVER:-array}"

# Bind Apache dynamically to Render's $PORT
sed -ri "s/Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure runtime directories exist and stay writable
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Ensure public storage symlink exists for media uploads
if [ ! -L public/storage ]; then
  php artisan storage:link || true
fi

# Refresh config and route caches when APP_KEY is configured
php artisan config:clear || true
php artisan route:clear || true
if [ -n "${APP_KEY:-}" ]; then
  php artisan config:cache
  php artisan route:cache
fi

# Apply database migrations automatically in production
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force
fi

exec apache2-foreground
