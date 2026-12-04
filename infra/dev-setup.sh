#!/bin/sh
# Sets up the checkout before the dev containers start; every step is skipped when already done
set -e

if [ composer.lock -nt vendor/autoload.php ]; then
    composer install --no-interaction
    touch vendor/autoload.php
fi
[ package-lock.json -ot node_modules/.package-lock.json ] || npm ci --no-audit --no-fund

grep -q '^APP_KEY=.' .env || php artisan key:generate
[ -L public/storage ] || php artisan storage:link

php artisan migrate --force --seed
