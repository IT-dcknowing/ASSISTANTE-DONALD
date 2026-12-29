#!/usr/bin/env bash
# Met Donalde à jour sur le serveur, en une commande :  bash scripts/mettre-a-jour.sh
# Sauvegardez la base avant. Tout est dans une fonction : git peut remplacer ce fichier pendant qu'il tourne.
mettre_a_jour() {
  set -e
  cd "$(dirname "$0")/.."
  git checkout -- public/build
  git pull --ff-only origin main
  composer install --no-dev --optimize-autoloader --no-interaction
  php artisan donalde:mise-a-jour
}
mettre_a_jour "$@"; exit
