#!/bin/sh
# Start the public demo: fresh demo data, then serve.
# Everything a visitor changes (and every uploaded photo) is gone at the next start – on a free host that
# is whenever the site wakes up after being idle. That is intended: the demo cleans itself.
set -e
cd "$(dirname "$0")/.."

# No secret to look after: without an APP_KEY from the host a new one is made at each start
# (logins do not survive a restart anyway, because the database is rebuilt).
if [ -z "$APP_KEY" ]; then
    APP_KEY="$(php artisan key:generate --show)"
    export APP_KEY
fi

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

export DB_DATABASE="${DB_DATABASE:-$(pwd)/database/database.sqlite}"
rm -f "$DB_DATABASE"
rm -rf storage/app/private/*-photos
touch "$DB_DATABASE"
php artisan migrate --seed --force

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}"
