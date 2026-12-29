#!/usr/bin/env bash
# Met Donalde à jour en une commande : code, dépendances, interface (CSS/JS),
# base de données et comptes d'accès.
set -euo pipefail
cd "$(dirname "$0")/.."

git pull
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction
npm install
npm run build
# La migration crée aussi les comptes manquants (scripts/acces.env ou .env).
php artisan migrate --force
php artisan optimize:clear
echo "Donalde est à jour."
