@echo off
rem Start the API. Works in plain cmd too: finds Laragons PHP if php is not on PATH.
cd /d "%~dp0"
where php >nul 2>nul
if errorlevel 1 for /d %%d in (D:\laragon-portable\bin\php\* C:\laragon\bin\php\*) do if exist "%%d\php.exe" set "PATH=%%d;%PATH%"
where php >nul 2>nul
if errorlevel 1 (echo *** PHP not found. Open Laragon and click Start All, or tell Claude where PHP is. *** & exit /b 1)
php -v | findstr /b PHP
echo Updating the database (new tables and content, if any) ...
php spark migrate --all || (echo *** Database update failed. Is MySQL running in Laragon? *** & exit /b 1)
echo Starting the API on http://localhost:8080 - keep this window open.
php spark serve
