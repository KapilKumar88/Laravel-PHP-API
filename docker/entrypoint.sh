#!/bin/sh
set -e

[ -f .env ] || cp .env.example .env

composer install --no-interaction --prefer-dist

grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

php artisan migrate --force

# Seed only an empty database, so restarts don't duplicate the demo data.
users=$(php -r '$db = new PDO("mysql:host=".getenv("DB_HOST").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); echo $db->query("SELECT COUNT(*) FROM users")->fetchColumn();')
[ "$users" != "0" ] || php artisan db:seed --force

[ -L public/storage ] || php artisan storage:link

exec "$@"
