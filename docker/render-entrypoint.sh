#!/bin/sh
# Starts the deployed app: prepares the database, then serves the website and the API with Apache on $PORT.
set -e
cd /app

PORT="${PORT:-10000}"
sed -i "s/^Listen 80\$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# artisan runs as the web user, so the files it writes (logs, caches) can be used by Apache afterwards
artisan() { runuser -u www-data -- php artisan "$@"; }

artisan migrate --force

# The first administrator, from ADMIN_EMAIL / ADMIN_PASSWORD (only when that email has no account yet).
artisan admin:ensure

# Capstone defense: set SEED_DEMO=true to load the demo accounts and data once (only into an empty database).
if [ "$SEED_DEMO" = "true" ]; then
  artisan demo:seed-once
fi

# Settings are read once and kept: faster, and no dependence on the environment at request time.
artisan config:cache

exec apache2-foreground
