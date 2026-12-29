@echo off
REM Met Donalde à jour sous Windows en une commande : code, dépendances,
REM interface (CSS/JS), base de données et comptes d'accès.
REM Usage : scripts\installer.bat
cd /d "%~dp0.."

git pull || exit /b 1
set COMPOSER_ALLOW_SUPERUSER=1
call composer install --no-interaction || exit /b 1
call npm install || exit /b 1
call npm run build || exit /b 1
REM La migration crée aussi les comptes manquants (scripts\acces.env ou .env).
php artisan migrate --force || exit /b 1
php artisan optimize:clear
echo.
echo Donalde est a jour. Lancez : php artisan serve
