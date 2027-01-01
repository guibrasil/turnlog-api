#!/usr/bin/env bash
#
# Updates the production server, https://turnlog-api.guibrasilmed.com. The QA server is deploy-qa.sh.
#
#   ./deploy.sh check   Shows what runs there and what is missing. It changes nothing
#   ./deploy.sh         Makes a backup, closes the API, updates it to main and opens it again
#   ./deploy.sh back    Puts the last backup back. What was saved since then is lost
#
# What happens on the server is in bin/update-production.sh. Try a change to either with bin/test-deploy.

set -euo pipefail

cd "$(dirname "$0")"

# Next to this script in the rehearsal, which has both in one folder.
server_script=bin/update-production.sh
[ -f "$server_script" ] || server_script=update-production.sh

# The script goes in through the connection, so the server always runs this version of it.
on_server() {
  ssh hostinger "bash -s -- $1" < "$server_script"
}

case "${1:-update}" in
  check)
    on_server check
    ;;
  update)
    echo "==> Updating production..."
    on_server update
    echo "==> Done."
    ;;
  back)
    echo "This puts back the code, settings, pictures and database of the last backup."
    echo "Everything saved on production since then is lost."
    printf 'Type "go back" to continue: '
    read -r answer
    if [ "$answer" != "go back" ]; then
      echo "Nothing was changed."
      exit 1
    fi
    on_server back
    echo "==> Done."
    ;;
  *)
    echo "usage: ./deploy.sh [check | back]" >&2
    exit 1
    ;;
esac
