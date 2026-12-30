#!/usr/bin/env bash
#
# Deploys the QA server, https://turnlog-api-qa.guibrasilmed.com. It never touches production: that is deploy.sh.
#
#   ./deploy-qa.sh setup   Once: downloads the code, and creates .env with a new APP_KEY
#   ./deploy-qa.sh         Each time: updates to main. Also needed after changing .env
#
# Between the two, type the database, email, Apple, Google and Discogs settings into the QA server's .env.
# Use a database made only for QA. Never change APP_KEY afterwards, or saved Apple sign-ins can't be read.

set -euo pipefail

SETUP='
  set -eu
  site=~/domains/turnlog-api-qa.guibrasilmed.com

  if [ ! -d "$site" ]; then
    echo "error: add the website turnlog-api-qa.guibrasilmed.com in Hostinger first"
    exit 1
  fi
  if [ -e "$site/app" ]; then
    echo "error: $site/app already exists. Setup runs only once"
    exit 1
  fi
  if ! php -r "exit(PHP_VERSION_ID >= 80300 ? 0 : 1);"; then
    echo "error: PHP 8.3 or later is needed"
    exit 1
  fi

  # Works in another folder until all of it is ready, so a failed setup can be run again.
  rm -rf "$site/app.new"

  echo "--- git clone"
  git clone --branch main https://github.com/guibrasil/turnlog-api.git "$site/app.new"
  cd "$site/app.new"

  echo "--- composer install"
  composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

  echo "--- .env"
  umask 077
  cp .env.example .env
  chmod 600 .env
  printf "\n# The QA server. Type the empty ones.\n" >> .env

  # Moves the setting to the end of the file, with its value for QA.
  setting() {
    grep -vE "^(# )?$1=" .env > .env.new
    echo "$1=$2" >> .env.new
    mv .env.new .env
  }
  setting APP_ENV staging
  setting APP_DEBUG false
  setting APP_URL https://turnlog-api-qa.guibrasilmed.com
  setting LOG_STACK daily
  setting LOG_LEVEL warning
  setting SESSION_DRIVER file
  setting QUEUE_CONNECTION sync
  setting CACHE_STORE file
  setting DB_CONNECTION mysql
  setting DB_HOST localhost
  setting DB_PORT 3306
  setting DB_DATABASE ""
  setting DB_USERNAME ""
  setting DB_PASSWORD ""
  setting MAIL_MAILER smtp
  setting MAIL_HOST smtp.resend.com
  setting MAIL_PORT 587
  setting MAIL_USERNAME resend
  setting MAIL_PASSWORD ""
  setting MAIL_FROM_ADDRESS no-reply@mail-qa.guibrasilmed.com
  setting MAIL_FROM_NAME "\"Turnlog QA\""
  setting APPLE_CLIENT_ID com.guibrasil.turnlog.qa
  setting APPLE_TEAM_ID ""
  setting APPLE_KEY_ID ""
  setting APPLE_PRIVATE_KEY ""
  setting GOOGLE_CLIENT_IDS ""
  setting DISCOGS_TOKEN ""
  php artisan key:generate --force

  cd "$site"
  mv app.new app

  echo "--- The website folder, to connect to app/public:"
  ls -la "$site"
'

DEPLOY='
  set -eu
  cd ~/domains/turnlog-api-qa.guibrasilmed.com/app

  # Stops if the settings are those of another server.
  if ! grep -qx "APP_ENV=staging" .env || ! grep -qx "APP_URL=https://turnlog-api-qa.guibrasilmed.com" .env; then
    echo "error: .env is not the one of the QA server"
    exit 1
  fi
  if ! grep -qE "^DB_DATABASE=.+" .env; then
    echo "error: type the QA database into .env first"
    exit 1
  fi

  echo "--- git pull"
  git pull --ff-only origin main

  echo "--- composer install"
  composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

  # The old settings may be cached, with another database.
  echo "--- config:clear"
  php artisan config:clear

  echo "--- package:discover"
  php artisan package:discover --ansi

  echo "--- migrate"
  php artisan migrate --force

  echo "--- optimize"
  php artisan optimize
'

case "${1:-deploy}" in
  setup)
    echo "==> Setting up the QA server..."
    ssh hostinger "$SETUP"
    echo "==> Done. Now type the missing settings into .env, then run ./deploy-qa.sh"
    ;;
  deploy)
    echo "==> Deploying to the QA server..."
    ssh hostinger "$DEPLOY"
    echo "==> Done."
    ;;
  *)
    echo "usage: ./deploy-qa.sh [setup]"
    exit 1
    ;;
esac
