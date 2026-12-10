#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-80}"

if ! [[ "${PORT}" =~ ^[0-9]+$ ]] || [ "${PORT}" -lt 1 ] || [ "${PORT}" -gt 65535 ]; then
    echo "Invalid PORT value: ${PORT}" >&2
    exit 1
fi

# Bind Apache dynamically to PORT (Render, Railway, Fly.io, or local Docker)
printf 'Listen %s\n' "${PORT}" > /etc/apache2/ports.conf
sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure runtime storage directories exist and are writable by Apache
mkdir -p /var/www/html/storage/generated/uploads
chown -R www-data:www-data /var/www/html/storage
chmod -R 0775 /var/www/html/storage

exec apache2-foreground
