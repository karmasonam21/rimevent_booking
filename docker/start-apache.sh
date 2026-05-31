#!/bin/sh
set -eu

: "${PORT:=10000}"

sed -ri "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/uploads /var/www/html/storage/sessions

if [ -d /var/www/seed/uploads ] && [ -z "$(find /var/www/html/uploads -mindepth 1 -maxdepth 1 2>/dev/null)" ]; then
    cp -a /var/www/seed/uploads/. /var/www/html/uploads/
fi

chown -R www-data:www-data /var/www/html/uploads /var/www/html/storage

exec apache2-foreground
