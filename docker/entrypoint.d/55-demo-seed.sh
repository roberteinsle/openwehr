#!/bin/sh
# Demo instance only (DEMO_MODE=true): fills an empty database with the sample Wehr FF Musterstadt.
# Runs after the migrations; a database that already has Kameraden is left alone (the nightly reset renews it).
if [ "$DEMO_MODE" = "true" ]; then
    php /var/www/html/artisan demo:reset --if-empty --no-interaction || echo "demo:reset failed"
fi
