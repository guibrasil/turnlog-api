#!/usr/bin/env bash
set -euo pipefail

echo "==> Deploying to Hostinger..."

ssh hostinger '
  set -e
  cd ~/domains/turnlog-api.guibrasilmed.com/app

  echo "--- git pull"
  git pull origin main

  echo "--- composer install"
  composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

  echo "--- package:discover"
  php artisan package:discover --ansi

  echo "--- migrate"
  php artisan migrate --force

  echo "--- optimize"
  php artisan optimize
'

echo "==> Done."
