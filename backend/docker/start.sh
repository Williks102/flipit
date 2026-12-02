#!/bin/sh
set -e

# Render fournit le port dans $PORT (10000 par défaut)
PORT="${PORT:-10000}"
sed -ri "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Migrations automatiques à chaque déploiement
php artisan migrate --force

# Catégories de base (idempotent : firstOrCreate)
php artisan db:seed --class=CategorySeeder --force

# Caches de production
php artisan config:cache
php artisan route:cache

exec apache2-foreground
