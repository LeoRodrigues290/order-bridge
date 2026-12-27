#!/bin/sh
# Prepares a fresh clone and starts the app. Each step is safe to repeat.
set -eu

[ -f .env ] || cp .env.example .env
composer install --no-interaction --no-progress
grep -q '^APP_KEY=.' .env || php artisan key:generate
php artisan migrate --force

exec frankenphp php-server --listen :8000 --root public/
