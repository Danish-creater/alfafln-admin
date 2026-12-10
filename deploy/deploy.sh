#!/usr/bin/env bash
# Update the API on EC2:  cd /var/www/alfafln-admin && sudo bash deploy/deploy.sh main
set -euo pipefail
export COMPOSER_ALLOW_SUPERUSER=1
git fetch --all --prune
git checkout "${1:-main}"
git pull --ff-only
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php spark migrate --all
chown -R www-data:www-data writable 2>/dev/null || sudo chown -R www-data:www-data writable
sudo systemctl reload php8.3-fpm || sudo systemctl reload php-fpm
echo "deployed $(git rev-parse --short HEAD)"
