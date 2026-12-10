#!/usr/bin/env bash
# =====================================================================================
# ALfA FLN API — one-time setup of a fresh Ubuntu 24.04 EC2 instance (pilot, no domain).
#
#   cd ~ && git clone https://github.com/GETI-EDU/alfafln-admin.git
#   sudo bash alfafln-admin/deploy/ec2-setup.sh
#
# It asks for the RDS endpoint, database user + password, the Amplify web address and the
# super admin's mobile + name, then:
#   installs Nginx + PHP 8.3 + Composer, moves the code to /var/www/alfafln-admin, writes .env
#   (production, new JWT secret, OTP debug off), creates the database, runs migrations
#   (tables + teaching content), seeds base data, imports ~/schools.csv if present,
#   creates the super admin (password alfafln), and gets a free HTTPS certificate for
#   <public-ip>.sslip.io (a free name that points at this server's IP).
# Re-running is safe: existing .env, database rows and users are kept.
# =====================================================================================
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Run with sudo: sudo bash $0"; exit 1; }
SRC="$(cd "$(dirname "$0")/.." && pwd)"
APP=/var/www/alfafln-admin
HOME_DIR="$(getent passwd "${SUDO_USER:-ubuntu}" | cut -d: -f6)"

echo "== 1/8 Packages"
export DEBIAN_FRONTEND=noninteractive
if ! swapon --show | grep -q swap; then   # t3.micro has 1 GB RAM: give Composer room
  fallocate -l 1G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
apt-get update -qq
apt-get install -y -qq nginx php8.3-fpm php8.3-cli php8.3-mysql php8.3-intl php8.3-mbstring php8.3-curl \
  php8.3-xml php8.3-zip composer git unzip mysql-client certbot python3-certbot-nginx >/dev/null
timedatectl set-timezone Asia/Kolkata || true

IP="$(curl -s http://checkip.amazonaws.com | tr -d '[:space:]')"
HOST="${IP//./-}.sslip.io"
echo "   Public IP $IP  →  API address https://$HOST"

echo "== 2/8 Your details (typed here, kept only on this server)"
ENVF="$APP/.env"
if [ -f "$ENVF" ]; then
  echo "   .env already exists — keeping it."
else
  read -rp "   RDS endpoint (e.g. alfafln-db.xxxx.ap-south-1.rds.amazonaws.com): " DBHOST
  read -rp "   Database master username [admin]: " DBUSER; DBUSER=${DBUSER:-admin}
  read -rsp "   Database master password: " DBPASS; echo
  read -rp "   Amplify web address (e.g. https://main.d1abc.amplifyapp.com) — Enter to fill in later: " WEB
fi
read -rp "   Super admin mobile (10 digits) [9000000001]: " SAMOB; SAMOB=${SAMOB:-9000000001}
read -rp "   Super admin name [Programme Admin]: " SANAME; SANAME=${SANAME:-Programme Admin}
read -rp "   Email for the HTTPS certificate notices (Enter to skip): " MAIL

echo "== 3/8 Code"
if [ "$SRC" != "$APP" ]; then
  mkdir -p /var/www
  if [ -d "$APP/.git" ]; then git -C "$APP" pull --ff-only || true; else cp -a "$SRC" "$APP"; fi
fi
git config --global --add safe.directory "$APP"
cd "$APP"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader -q

echo "== 4/8 Settings (.env)"
if [ ! -f "$ENVF" ]; then
  cat > "$ENVF" <<ENV
CI_ENVIRONMENT = production
app.baseURL = 'https://$HOST/'
app.indexPage = ''
app.appTimezone = 'Asia/Kolkata'

database.default.hostname = $DBHOST
database.default.database = alfafln
database.default.username = $DBUSER
database.default.password = '$DBPASS'
database.default.DBDriver = MySQLi
database.default.port = 3306
database.default.charset = utf8mb4
database.default.DBCollat = utf8mb4_unicode_ci

alfa.jwtSecret = $(openssl rand -hex 32)
alfa.corsOrigins = '${WEB:-http://localhost:5173}'
alfa.defaultPassword = 'alfafln'

# MSG91 not set up yet: forgot-password SMS will not be sent until these are filled in.
alfa.otpDebug = false
alfa.msg91AuthKey =
alfa.msg91TemplateId =
ENV
  chmod 640 "$ENVF"
fi
chown -R www-data:www-data "$APP/writable"
chgrp www-data "$ENVF"

echo "== 5/8 Database"
DBHOST_E=$(grep -E '^database.default.hostname' "$ENVF" | sed 's/.*= *//')
DBUSER_E=$(grep -E '^database.default.username' "$ENVF" | sed 's/.*= *//')
DBPASS_E=$(grep -E '^database.default.password' "$ENVF" | sed "s/.*= *//; s/^'//; s/'$//")
MYSQL_PWD="$DBPASS_E" mysql -h "$DBHOST_E" -u "$DBUSER_E" -e \
  "CREATE DATABASE IF NOT EXISTS alfafln CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
  || { echo "*** Cannot reach the database. Check the RDS endpoint, password, and that RDS allows this EC2 (step 2 of the guide)."; exit 1; }
php spark migrate --all
php spark db:seed BaseDataSeeder || true
if [ -f "$HOME_DIR/schools.csv" ]; then
  php spark schools:import "$HOME_DIR/schools.csv"
else
  echo "   (no ~/schools.csv — schools can be imported later: php spark schools:import /full/path/schools.csv)"
fi
php spark user:create superadmin "$SAMOB" "$SANAME" || echo "   (super admin $SAMOB already exists)"
chown -R www-data:www-data "$APP/writable"   # files spark just wrote as root

echo "== 6/8 Web server"
sed -e "s/server_name .*/server_name $HOST;/" deploy/nginx-alfafln-api.conf > /etc/nginx/conf.d/alfafln-api.conf
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
systemctl enable --now php8.3-fpm nginx >/dev/null

echo "== 7/8 HTTPS certificate for $HOST"
if [ -n "${MAIL:-}" ]; then M=(-m "$MAIL"); else M=(--register-unsafely-without-email); fi
certbot --nginx -d "$HOST" --non-interactive --agree-tos --redirect "${M[@]}" \
  || echo "*** Certificate not issued. Check that the EC2 security group allows HTTP (80) and HTTPS (443) from anywhere, then run: sudo certbot --nginx -d $HOST"

echo "== 8/8 Check"
sleep 1
curl -s "https://$HOST/api/v1/health" || curl -s "http://$HOST/api/v1/health" || true
echo
echo "================================================================"
echo " API ready:  https://$HOST/api/v1"
echo " In Amplify set  VITE_API_BASE_URL = https://$HOST/api/v1"
echo " Super admin: $SAMOB  /  password: alfafln"
echo " After Amplify gives you its web address, put it in $ENVF (alfa.corsOrigins)"
echo " and run:  sudo systemctl reload php8.3-fpm"
echo "================================================================"
