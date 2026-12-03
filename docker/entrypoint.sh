#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Configure Apache to listen on Render's dynamic $PORT
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure uploads remain writable if a Render persistent disk is mounted at /var/www/html/uploads
mkdir -p /var/www/html/uploads/store /var/www/html/uploads/products /var/www/html/uploads/videos
chown -R www-data:www-data /var/www/html/uploads || true

exec apache2-foreground
