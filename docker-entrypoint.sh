#!/bin/bash
set -e

echo "Application runtime: PHP $(php -r 'echo PHP_VERSION;') | OpenSSL $(php -r 'echo defined("OPENSSL_VERSION_TEXT") ? OPENSSL_VERSION_TEXT : "unavailable";') | Hostname $(hostname)"

# Make sure uploads directories exist and are writable
mkdir -p /var/www/html/uploads/govt_ids
mkdir -p /var/www/html/uploads/profiles
mkdir -p /var/www/html/uploads/providers
chown -R www-data:www-data /var/www/html/uploads

# Ensure generated thumbnail/cache files can be written after bind mounts are applied.
mkdir -p /var/www/html/cache/thumbs
chown www-data:www-data /var/www/html/cache /var/www/html/cache/thumbs

# Run database migrations once at container startup
php /var/www/html/run_migrations.php || true

# Run the database-backed matching scheduler independently of web sessions.
(
    su -s /bin/sh www-data -c 'while true; do php /var/www/html/api/background_global_sync.php --automatic; sleep 300; done'
) >/proc/1/fd/1 2>&1 &

# Execute the CMD from the Dockerfile
exec "$@"
