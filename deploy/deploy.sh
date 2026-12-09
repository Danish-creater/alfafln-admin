#!/usr/bin/env bash
# Run on the EC2 instance from /var/www/alfafln-admin (or call over SSH from CI).
set -euo pipefail
git fetch --all --prune
git checkout "${1:-main}"
git pull --ff-only
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php spark migrate --all
php spark optimize || true
sudo systemctl reload php8.3-fpm || sudo systemctl reload php-fpm
echo "deployed $(git rev-parse --short HEAD)"
