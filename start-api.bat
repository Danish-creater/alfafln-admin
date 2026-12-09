@echo off
rem Start the API (after setup-local.bat has been run once). Run from the Laragon terminal.
cd /d "%~dp0"
php spark serve
