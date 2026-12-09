@echo off
rem ALfA API - first-time local setup. Run from the Laragon terminal inside alfafln-admin:  setup-local.bat
cd /d "%~dp0"
echo === Restoring writable folders ===
git checkout -- writable
if not exist writable\cache mkdir writable\cache
if not exist writable\logs mkdir writable\logs
if not exist writable\session mkdir writable\session
if not exist writable\debugbar mkdir writable\debugbar
if not exist .env if exist local-env.txt move local-env.txt .env
if not exist vendor\autoload.php (echo === Installing PHP packages === & call composer install --no-interaction || goto :fail)
echo === Creating tables ===
php spark migrate || goto :fail
echo === Base data ===
php spark db:seed BaseDataSeeder || goto :fail
echo === Importing 27,841 schools (about a minute) ===
php spark schools:import "%~dp0..\schools.csv" || goto :fail
echo === Super admin login ===
php spark user:create superadmin 9000000001 "Programme Admin"
echo.
echo Setup done. Starting the API on http://localhost:8080 - keep this window open.
php spark serve
goto :eof
:fail
echo.
echo *** A step failed. Copy the first lines of the error above and send them to Claude. ***
exit /b 1
