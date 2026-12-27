#!/bin/sh
# Prepares a fresh clone and starts the app. Each step is safe to repeat.
set -eu

[ -f .env ] || cp .env.example .env
composer install --no-interaction --no-progress
if [ ! -f public/build/manifest.json ] \
    || [ -n "$(find resources/panel package-lock.json vite.config.ts -newer public/build/manifest.json)" ]; then
    npm ci --no-audit --no-fund
    npm run build
fi
grep -q '^APP_KEY=.' .env || php artisan key:generate
if ! grep -q '^STORE_WEBHOOK_SECRET=.' .env; then
    sed -i '/^STORE_WEBHOOK_SECRET=/d' .env
    echo "STORE_WEBHOOK_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')" >> .env
fi
php artisan migrate --force

exec frankenphp php-server --listen :8000 --root public/
