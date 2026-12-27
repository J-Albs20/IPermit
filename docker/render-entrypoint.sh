#!/bin/sh
# Starts the deployed app: prepares the database, then serves the website and the API on $PORT.
set -e
cd /app

# Without R2 the uploads stay on the container's own disk (lost on restart): link them at least so they show.
php artisan storage:link >/dev/null 2>&1 || true

php artisan migrate --force

# Capstone defense: set SEED_DEMO=true to load the demo accounts and data once (only into an empty database).
if [ "$SEED_DEMO" = "true" ]; then
  php artisan demo:seed-once
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}"
