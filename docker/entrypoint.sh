#!/bin/sh
# ALfA FLN API container start (Render, or any Docker host).
# Settings come from environment variables (see docs/07-deployment.md, "Render"):
#   DB_HOST DB_PORT DB_NAME DB_USER DB_PASSWORD DB_SSL DB_SSL_CA   JWT_SECRET CORS_ORIGINS APP_URL
#   SUPERADMIN_MOBILE SUPERADMIN_NAME SCHOOLS_CSV_URL   MSG91_AUTH_KEY MSG91_TEMPLATE_ID OTP_DEBUG
#   MASTER_SCHOOLS_CSV_URL MASTER_TEACHERS_CSV_URL MASTER_IMPORT
# Every start: write .env, wait for the database, migrate (tables + teaching content), seed base data,
# create the super admin if missing, import schools once (if SCHOOLS_CSV_URL is set and none exist).
set -e
cd /var/www/app
PORT="${PORT:-10000}"

: "${DB_HOST:?Set DB_HOST}" "${DB_USER:?Set DB_USER}" "${DB_PASSWORD:?Set DB_PASSWORD}" "${JWT_SECRET:?Set JWT_SECRET (32+ random characters)}"

if [ -n "$DB_SSL_CA" ]; then
  printf '%s\n' "$DB_SSL_CA" > /var/www/app/writable/db-ca.pem
  export DB_SSL_CA_FILE=/var/www/app/writable/db-ca.pem
  export DB_SSL="${DB_SSL:-true}"
fi

cat > .env <<ENV
CI_ENVIRONMENT = production
app.baseURL = '${APP_URL:-http://localhost:${PORT}/}'
app.indexPage = ''
app.appTimezone = 'Asia/Kolkata'
database.default.hostname = ${DB_HOST}
database.default.port = ${DB_PORT:-3306}
database.default.database = ${DB_NAME:-alfafln}
database.default.username = ${DB_USER}
database.default.password = '${DB_PASSWORD}'
database.default.DBDriver = MySQLi
database.default.charset = utf8mb4
database.default.DBCollat = utf8mb4_unicode_ci
alfa.jwtSecret = ${JWT_SECRET}
alfa.corsOrigins = '${CORS_ORIGINS:-http://localhost:5173}'
alfa.defaultPassword = 'alfafln'
alfa.otpDebug = ${OTP_DEBUG:-false}
alfa.msg91AuthKey = ${MSG91_AUTH_KEY:-}
alfa.msg91TemplateId = ${MSG91_TEMPLATE_ID:-}
ENV

echo "== waiting for the database"
SCHOOLS=$(php docker/db-ready.php)

echo "== updating tables and content"
php spark migrate --all
php spark db:seed BaseDataSeeder

if [ -n "$SUPERADMIN_MOBILE" ]; then
  php spark user:create superadmin "$SUPERADMIN_MOBILE" "${SUPERADMIN_NAME:-Programme Admin}" || echo "   super admin $SUPERADMIN_MOBILE already there"
fi

if [ -n "$SCHOOLS_CSV_URL" ] && [ "${SCHOOLS:-0}" = "0" ]; then
  echo "== importing schools (first start only)"
  if curl -fsSL "$SCHOOLS_CSV_URL" -o /tmp/schools.csv; then php spark schools:import /tmp/schools.csv || echo "   school import failed — the API still starts"; else echo "   could not download SCHOOLS_CSV_URL"; fi
  rm -f /tmp/schools.csv
fi

# master database (schools + teacher logins). The migration LoadMasterData loads it once if the
# CSVs are reachable; MASTER_IMPORT=true re-runs it on every start (safe: nothing is duplicated).
if [ "${MASTER_IMPORT:-false}" = "true" ]; then
  echo "== loading master data"
  php spark master:import || echo "   master data not loaded — the API still starts"
fi

if [ "${DEMO_ACCOUNTS:-false}" = "true" ]; then
  php spark demo:accounts || echo "   demo accounts not created"
fi

chown -R www-data:www-data writable
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "== API listening on port ${PORT}"
exec apache2-foreground
