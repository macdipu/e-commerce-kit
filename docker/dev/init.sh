#!/bin/sh
# Runs once on every "up", before the app starts. Safe to repeat.
set -eu

[ -f .env ] || cp .env.example .env
composer install --no-interaction
npm ci
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force
[ -e public/storage ] || ln -s ../storage/app/public public/storage
php artisan migrate --force

# Seed (roles, locations, demo products in demo mode) only into an empty database.
users=$(MYSQL_PWD="$DB_PASSWORD" mariadb --skip-ssl -h "$DB_HOST" -u "$DB_USERNAME" -N -e \
    "SELECT COUNT(*) FROM users" "$(sed -n 's/^DB_DATABASE=//p' .env)")
[ "$users" != "0" ] || php artisan db:seed --force
