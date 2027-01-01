#!/usr/bin/env bash
#
# Runs on the production server. Use it only through deploy.sh, which explains the three actions.
#
# It never prints the value of a setting, only its name.

set -euo pipefail
shopt -s inherit_errexit # A check that can't run must never look like one without problems.

site=$HOME/domains/turnlog-api.guibrasilmed.com
app=$site/app
backups=$HOME/turnlog-backups
backups_kept=3
counted_tables="users collections collection_items wishlists wishlist_items releases"

login=$(mktemp)   # The database's password, for its own tools. Only this account can read it.
state=unchanged   # unchanged, closed, changed or done. It decides what a failure means.

finish() {
  local code=$?
  rm -f "$login"
  [ "$code" = 0 ] && return

  case "$state" in
    unchanged)
      echo "error: stopped. Nothing was changed." >&2
      ;;
    closed)
      (cd "$app" && php artisan up) >&2 || true
      echo "error: stopped before any change. The API is open again." >&2
      ;;
    changed)
      echo "error: stopped halfway. THE API IS CLOSED. To put back what was there: ./deploy.sh back" >&2
      ;;
  esac
}
trap finish EXIT

fail() {
  echo "error: $1" >&2
  exit 1
}

# --- Settings -----------------------------------------------------------------

# Prints the names of the settings that are missing or wrong, one a line. Takes the app's folder.
wrong_settings() {
  php -r '
    require "$argv[1]/vendor/autoload.php";
    $settings = Dotenv\Dotenv::createArrayBacked($argv[1])->load();
    $expected = [
        "APP_ENV" => "production",
        "APP_DEBUG" => "false",
        "APP_URL" => "https://turnlog-api.guibrasilmed.com",
        "APPLE_CLIENT_ID" => "com.guibrasil.turnlog",
        "LOG_STACK" => "daily",
        "CACHE_STORE" => "file",
        "QUEUE_CONNECTION" => "sync",
        "MAIL_MAILER" => "smtp",
    ];
    $needed = [
        "APP_KEY", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD",
        "MAIL_HOST", "MAIL_PORT", "MAIL_USERNAME", "MAIL_PASSWORD", "MAIL_FROM_ADDRESS",
        "APPLE_TEAM_ID", "APPLE_KEY_ID", "APPLE_PRIVATE_KEY", "GOOGLE_CLIENT_IDS", "DISCOGS_TOKEN",
    ];
    foreach ($expected as $name => $value) {
        if (($settings[$name] ?? null) !== $value) {
            echo "$name should be $value\n";
        }
    }
    foreach ($needed as $name) {
        if (in_array($settings[$name] ?? "", ["", "null"], true)) {
            echo "$name is missing\n";
        }
    }
  ' "$1"
}

# Saves the database login of an app's settings for the database's own tools. Sets $database.
use_database_of() {
  database=$(php -r '
    require "$argv[1]/vendor/autoload.php";
    $settings = Dotenv\Dotenv::createArrayBacked($argv[1])->load();
    $quoted = fn (string $name, string $default = ""): string => "\"".addcslashes($settings[$name] ?? $default, "\\\"")."\"";
    file_put_contents($argv[2], implode("\n", [
        "[client]",
        "host=".$quoted("DB_HOST", "localhost"),
        "port=".$quoted("DB_PORT", "3306"),
        "user=".$quoted("DB_USERNAME"),
        "password=".$quoted("DB_PASSWORD"),
        "default-character-set=utf8mb4",
        "",
    ]));
    echo $settings["DB_DATABASE"] ?? "";
  ' "$1" "$login")
  [ -n "$database" ] || fail "DB_DATABASE is missing"
}

# --- Database -----------------------------------------------------------------

# MariaDB's tools have two names, depending on the version.
database_tool() {
  command -v "$1" || command -v "$2" || fail "the server has neither $1 nor $2"
}

sql() {
  "$(database_tool mariadb mysql)" --defaults-extra-file="$login" --batch --skip-column-names "$database" --execute="$1"
}

count_records() {
  local table
  for table in $counted_tables; do
    echo "$table $(sql "select count(*) from $table")"
  done
}

missing_migrations() {
  comm -23 \
    <(git -C "$app" ls-tree --name-only origin/main database/migrations/ | sed -e 's|.*/||' -e 's|\.php$||' | LC_ALL=C sort) \
    <(sql "select migration from migrations" | LC_ALL=C sort)
}

# --- Backups ------------------------------------------------------------------

# Makes a whole copy, and stops when it can't be read back. Takes the reason: update or back. Sets $backup.
make_backup() {
  backup=$backups/$(date -u +%Y-%m-%d-%H%M%S)-$1
  mkdir -p "$backup"
  chmod 700 "$backups" "$backup" # It holds every setting and email address.
  count_records > "$backup/counts"
  "$(database_tool mariadb-dump mysqldump)" --defaults-extra-file="$login" \
    --single-transaction --quick --no-tablespaces "$database" | gzip > "$backup/database.sql.gz"
  tar -czf "$backup/app.tar.gz" -C "$site" --exclude=app/storage/logs app
  check_backup "$backup"
}

check_backup() {
  [ -s "$1/counts" ] \
    && gzip --test "$1/database.sql.gz" 2> /dev/null \
    && [[ "$(gzip -dc "$1/database.sql.gz" | tail -n 1)" == "-- Dump completed"* ]] \
    && tar -tzf "$1/app.tar.gz" > /dev/null 2>&1 \
    || fail "the backup $(basename "$1") can't be read"
}

# The names start with the date, so the last is the newest. Takes the reason.
list_backups() {
  find -L "$backups" -mindepth 1 -maxdepth 1 -type d -name "*-$1" 2> /dev/null | LC_ALL=C sort
}

delete_old_backups() {
  list_backups "$1" | head -n "-$backups_kept" | while IFS= read -r old; do
    rm -rf -- "$old"
  done
}

# --- Checks -------------------------------------------------------------------

# Prints everything that stops an update, one a line.
problems() {
  local tool
  for tool in composer gzip tar; do
    command -v "$tool" > /dev/null || echo "the server needs $tool"
  done
  command -v mariadb-dump > /dev/null || command -v mysqldump > /dev/null || echo "the server needs mariadb-dump"
  wrong_settings "$app"
  git -C "$app" status --porcelain --untracked-files=no | sed 's/^.. \(.*\)/\1 was changed on the server/'
  git -C "$app" merge-base --is-ancestor HEAD origin/main || echo "the server has commits that main doesn't"
  php -r '
    if (PHP_VERSION_ID < 80300) {
        echo "PHP 8.3 or later is needed\n";
    }
    foreach (["bcmath", "exif", "gd", "intl", "mbstring", "pdo_mysql"] as $name) {
        extension_loaded($name) || print("PHP needs the extension $name\n");
    }
  '
}

start() {
  # An earlier "back" was interrupted between its two last moves.
  if [ ! -e "$app" ] && [ -d "$site/app.replaced" ]; then
    mv "$site/app.replaced" "$app"
  fi
  [ -d "$app" ] || fail "$app doesn't exist"
  cd "$app"

  # Released when this ends, however it ends.
  exec 9> "$HOME/.turnlog-update.lock"
  flock --nonblock 9 || fail "another update is running"
}

check() {
  start
  git fetch --quiet origin main
  use_database_of "$app"

  echo "Code: $(git log -1 --format='%h, %cs'). $(git rev-list --count HEAD..origin/main) commits behind main ($(git rev-parse --short=7 origin/main))"
  echo "Open: $([ -f storage/framework/down ] && echo no || echo yes)"
  echo "PHP for commands: $(php -r 'echo PHP_VERSION;'). The website's own is in Hostinger"
  echo "Database: $(sql 'select version()'), $(missing_migrations | wc -l | tr -d ' ') changes to make"
  echo "Records: $(count_records | awk '{ printf "%s%s %s", separator, $2, $1 == "users" ? "accounts" : $1; separator = ", " }')"
  echo "  $(sql "select count(*) from users where email <> convert(email using ascii)") with an address that can't get a code"
  echo "Size: $(du -sh "$app" | cut -f1). Free: $(df -Ph "$HOME" | awk 'NR == 2 { print $4 }'), which may not be this account's limit"
  echo "Backups: $(list_backups update | wc -l | tr -d ' ')"

  local found
  found=$(problems)
  if [ -n "$found" ]; then
    echo "To solve before an update:"
    sed 's/^/  - /' <<< "$found"
    exit 1
  fi
  echo "Ready to update"
}

# --- Actions ------------------------------------------------------------------

update() {
  start
  git fetch --quiet origin main
  local found
  found=$(problems)
  if [ -n "$found" ]; then
    sed 's/^/  - /' <<< "$found" >&2
    fail "solve these first"
  fi
  use_database_of "$app"

  echo "--- close"
  state=closed
  php artisan down --retry=60
  sleep 2 # For the requests that had already started.

  echo "--- backup"
  make_backup update

  state=changed
  echo "--- git pull"
  git merge --quiet --ff-only origin/main

  echo "--- composer install"
  composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

  # The old settings are cached.
  echo "--- config:clear"
  php artisan config:clear
  php artisan package:discover

  echo "--- migrate"
  php artisan migrate --force

  echo "--- count"
  if ! count_records | diff "$backup/counts" - >&2; then
    fail "the number of records changed (< before, > after)"
  fi

  echo "--- optimize"
  php artisan optimize

  echo "--- open"
  php artisan up
  state=done
  delete_old_backups update
  echo "Updated to $(git rev-parse --short=7 HEAD). Backup: $(basename "$backup")"
}

back() {
  start
  rm -rf "$site/app.replaced" "$site/app.restoring"
  local from
  from=$(list_backups update | tail -n 1)
  [ -n "$from" ] || fail "there is no backup"
  check_backup "$from"

  # Everything comes from the backup, because the app that is there now may not work.
  mkdir "$site/app.restoring"
  tar -xpzf "$from/app.tar.gz" -C "$site/app.restoring" --strip-components=1
  use_database_of "$site/app.restoring"

  echo "--- close"
  state=changed
  # A failed update has already closed it, and may have left an app that can't run this.
  [ -f storage/framework/down ] || php artisan down --retry=60
  sleep 2

  echo "--- backup of what is there now"
  make_backup back

  echo "--- database"
  {
    echo "set foreign_key_checks = 0;"
    sql "select concat('drop table \`', table_name, '\`;') from information_schema.tables where table_schema = database()"
  } | "$(database_tool mariadb mysql)" --defaults-extra-file="$login" "$database"
  gzip -dc "$from/database.sql.gz" | "$(database_tool mariadb mysql)" --defaults-extra-file="$login" "$database"
  count_records | diff "$from/counts" - >&2 || fail "the number of records isn't that of the backup"

  echo "--- app"
  mkdir -p "$site/app.restoring/storage/logs"
  cp -a "$app/storage/logs/." "$site/app.restoring/storage/logs/"
  mv "$app" "$site/app.replaced"
  mv "$site/app.restoring" "$app"
  cd "$app"

  echo "--- open"
  php artisan up
  state=done
  rm -rf "$site/app.replaced"
  delete_old_backups back
  echo "Back to $(git rev-parse --short=7 HEAD), with the backup $(basename "$from")"
}

# The last line, so that the whole script has arrived before anything runs.
# No command may read from the connection, which carries this script.
case "${1:-}" in
  check | update | back) "$1" < /dev/null; exit ;;
  *) fail "use deploy.sh" ;;
esac
