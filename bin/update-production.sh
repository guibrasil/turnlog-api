#!/usr/bin/env bash
#
# Runs on the production server. Use it only through deploy.sh, which explains the three actions.
#
# It never prints the value of a setting or a record, only names and totals.

set -euo pipefail
shopt -s inherit_errexit # A check that can't run must never look like one without problems.

site=$HOME/domains/turnlog-api.guibrasilmed.com
app=$site/app
backups=$HOME/turnlog-backups
backups_kept=3
unfinished=$backups/unfinished # Names the backup to put back, from the first change until all has worked.
logs=$backups                  # Private, because an error can hold a record.
counted_tables="users social_accounts collections collection_items plays weekly_picks wishlists wishlist_items releases"

login=$(mktemp) # The database's password, for its own tools. Only this account can read it.
database=

# What a failure means:
#   unchanged   nothing has happened
#   closed      the API is closed, and nothing else has changed
#   changed     only "back" can repair it
state=unchanged

finish() {
  local code=$?
  # The connection may be gone, and this must be done anyway.
  set +e
  rm -rf "$login" "$backups/making" "$site/app.restoring"
  [ "$code" = 0 ] && return

  case "$state" in
    unchanged)
      echo "error: stopped. Nothing was changed." >&2
      ;;
    closed)
      rm -f "$unfinished"
      if (cd "$app" && php artisan up) > /dev/null 2>&1; then
        echo "error: stopped before any change. The API is open again." >&2
      else
        echo "error: stopped before any change, but the API can't be opened. Run on the server: php artisan up" >&2
      fi
      ;;
    changed)
      echo "error: stopped halfway. THE API IS CLOSED. To put back what was there: ./deploy.sh back" >&2
      ;;
  esac
}
trap finish EXIT
trap 'exit 129' HUP INT TERM
trap '' PIPE # Writing to a lost connection is then an ordinary error, which ends in finish.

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
        "APP_ENV" => ["production"],
        "APP_DEBUG" => ["false"],
        "APP_URL" => ["https://turnlog-api.guibrasilmed.com"],
        "APPLE_CLIENT_ID" => ["com.guibrasil.turnlog"],
        "DB_CONNECTION" => ["mysql", "mariadb"],
        "LOG_STACK" => ["daily"],
        "CACHE_STORE" => ["file"],
        "QUEUE_CONNECTION" => ["sync"],
        "MAIL_MAILER" => ["smtp"],
    ];
    $needed = [
        "APP_KEY", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD",
        "MAIL_HOST", "MAIL_PORT", "MAIL_USERNAME", "MAIL_PASSWORD", "MAIL_FROM_ADDRESS",
        "APPLE_TEAM_ID", "APPLE_KEY_ID", "APPLE_PRIVATE_KEY", "GOOGLE_CLIENT_IDS", "DISCOGS_TOKEN",
    ];
    $isEmpty = fn (string $name): bool => in_array($settings[$name] ?? "", ["", "null"], true);
    foreach ($expected as $name => $values) {
        if (! in_array($settings[$name] ?? null, $values, true)) {
            echo "$name should be ".implode(" or ", $values)."\n";
        }
    }
    foreach ($needed as $name) {
        if ($isEmpty($name)) {
            echo "$name is missing\n";
        }
    }
    // The app would use it instead of the other DB_ settings, which are those of the backup.
    if (! $isEmpty("DB_URL")) {
        echo "DB_URL should be empty\n";
    }
  ' "$1"
}

# Saves the database login of an app's settings for the database's own tools. Sets $database.
use_database_of() {
  database=$(php -r '
    require "$argv[1]/vendor/autoload.php";
    $settings = Dotenv\Dotenv::createArrayBacked($argv[1])->load();
    $lines = ["[client]", "default-character-set=utf8mb4"];
    $options = ["host" => "DB_HOST", "port" => "DB_PORT", "socket" => "DB_SOCKET", "user" => "DB_USERNAME", "password" => "DB_PASSWORD"];
    foreach ($options as $option => $name) {
        if (! in_array($settings[$name] ?? "", ["", "null"], true)) {
            $lines[] = $option."=\"".addcslashes($settings[$name], "\\\"")."\"";
        }
    }
    file_put_contents($argv[2], implode("\n", $lines)."\n");
    echo $settings["DB_DATABASE"] ?? "";
  ' "$1" "$login")
}

# --- Database -----------------------------------------------------------------

# MariaDB's tools have two names, depending on the version.
database_tool() {
  command -v "$1" || command -v "$2"
}

# Its errors can hold the login, so they aren't shown.
sql() {
  "$(database_tool mariadb mysql)" --defaults-extra-file="$login" --batch --skip-column-names "$database" --execute="$1" 2> /dev/null \
    || fail "the database refused a question"
}

database_answers() {
  [ -n "$database" ] && (sql "select 1") > /dev/null 2>&1
}

# Accounts, records and pictures, one kind a line. Takes the kinds, or uses all that exist.
count_records() {
  local kind kinds=${1:-}
  if [ -z "$kinds" ]; then
    local existing
    existing=$(sql "show tables")
    for kind in $counted_tables; do
      if grep -qx "$kind" <<< "$existing"; then
        kinds="$kinds $kind"
      fi
    done
    kinds="$kinds pictures"
  fi

  for kind in $kinds; do
    if [ "$kind" = pictures ]; then
      echo "pictures $(find "$app/storage/app" -type f -path '*/profile-pictures/*' | wc -l | tr -d ' ')"
    else
      echo "$kind $(sql "select count(*) from $kind")"
    fi
  done
}

# Takes a backup.
compare_records() {
  local now
  now=$(count_records "$(cut -d ' ' -f 1 "$1/counts" | tr '\n' ' ')")
  diff "$1/counts" - <<< "$now" >&2 || fail "the number of records changed (< before, > now)"
}

missing_migrations() {
  comm -23 \
    <(git -C "$app" ls-tree --name-only origin/main database/migrations/ | sed -e 's|.*/||' -e 's|\.php$||' | LC_ALL=C sort) \
    <(sql "select migration from migrations" | LC_ALL=C sort)
}

# --- Backups ------------------------------------------------------------------

# Makes a whole copy, which gets its name only when it can be read back. Takes the reason: update or back. Sets $backup.
make_backup() {
  local making=$backups/making
  mkdir -p "$backups"
  chmod 700 "$backups" # It holds every setting and email address.
  rm -rf "$making"
  mkdir "$making"

  count_records > "$making/counts"
  "$(database_tool mariadb-dump mysqldump)" --defaults-extra-file="$login" \
    --single-transaction --quick --no-tablespaces "$database" 2> "$logs/backup.log" | gzip > "$making/database.sql.gz" \
    || fail "the database couldn't be copied. Is the disk full? Details on the server, in turnlog-backups/backup.log"
  tar -czf "$making/app.tar.gz" -C "$site" --exclude=app/storage/logs app \
    || fail "the app couldn't be copied. Is the disk full?"
  check_backup "$making"

  backup=$backups/$(date -u +%Y-%m-%d-%H%M%S)-$1
  mv "$making" "$backup"
  chmod 700 "$backup"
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
  if [ -d "$backups" ]; then
    find -L "$backups" -mindepth 1 -maxdepth 1 -type d -name "*-$1" | LC_ALL=C sort
  fi
}

delete_old_backups() {
  list_backups "$1" | head -n "-$backups_kept" | while IFS= read -r old; do
    rm -rf -- "$old"
  done
}

# --- Checks -------------------------------------------------------------------

# Prints everything that stops an update, one a line.
problems() {
  if [ -e "$unfinished" ]; then
    echo "the last update or way back didn't finish. Run ./deploy.sh back"
  fi

  local tool
  for tool in composer gzip tar; do
    command -v "$tool" > /dev/null || echo "the server needs $tool"
  done
  database_tool mariadb-dump mysqldump > /dev/null || echo "the server needs mariadb-dump"

  wrong_settings "$app"
  database_answers || echo "the database refuses the DB_ settings"

  git -C "$app" status --porcelain --untracked-files=no | sed 's/^.. \(.*\)/\1 was changed on the server/'
  comm -12 \
    <(git -C "$app" ls-files --others | LC_ALL=C sort) \
    <(git -C "$app" ls-tree -r --name-only origin/main | LC_ALL=C sort) \
    | sed 's/$/ is on the server, and the update has another one/'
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
  command -v flock > /dev/null || fail "the server needs flock"

  # Released when this ends, however it ends.
  exec 9> "$HOME/.turnlog-update.lock"
  flock --nonblock 9 || fail "another update is running"

  # An earlier "back" was interrupted between its two last moves.
  if [ ! -e "$app" ] && [ -d "$site/app.replaced" ]; then
    mv "$site/app.replaced" "$app"
  fi
  [ -d "$app" ] || fail "the app's folder doesn't exist"
  cd "$app"
}

check() {
  start
  git fetch --quiet origin main
  use_database_of "$app"

  echo "Code: $(git log -1 --format='%h, %cs'). $(git rev-list --count HEAD..origin/main) commits behind main ($(git rev-parse --short=7 origin/main))"
  echo "Open: $([ -f storage/framework/down ] && echo no || echo yes)"
  echo "PHP for commands: $(php -r 'echo PHP_VERSION;'). The website's own is in Hostinger"
  if database_answers; then
    echo "Database: $(sql 'select version()'), $(missing_migrations | wc -l | tr -d ' ') changes to make"
    echo "Records: $(count_records | awk '{ printf "%s%s %s", separator, $2, $1 == "users" ? "accounts" : $1; separator = ", " }')"
    echo "  $(sql "select count(*) from users where email <> convert(email using ascii)") with an address that can't get a code"
  fi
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
  use_database_of "$app"
  local found
  found=$(problems)
  if [ -n "$found" ]; then
    sed 's/^/  - /' <<< "$found" >&2
    fail "solve these first"
  fi

  echo "--- close"
  state=closed
  php artisan down --retry=60
  sleep 2 # For the requests that had already started.

  echo "--- backup"
  make_backup update
  echo "$backup" > "$unfinished"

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
  php artisan migrate --force > "$logs/migrate.log" 2>&1 \
    || fail "a database change failed. Details on the server, in turnlog-backups/migrate.log"
  cat "$logs/migrate.log"

  echo "--- count"
  compare_records "$backup"

  echo "--- optimize"
  php artisan optimize

  echo "--- open"
  php artisan up
  rm "$unfinished"
  delete_old_backups update
  echo "Updated to $(git rev-parse --short=7 HEAD). Backup: $(basename "$backup")"
}

back() {
  start
  rm -rf "$site/app.replaced" "$site/app.restoring"

  local from
  if [ -s "$unfinished" ]; then
    from=$(cat "$unfinished")
  else
    from=$(list_backups update | tail -n 1)
  fi
  [ -n "$from" ] || fail "there is no backup"
  check_backup "$from"

  # Everything comes from the backup, because the app that is there now may not work.
  mkdir "$site/app.restoring"
  tar -xpzf "$from/app.tar.gz" -C "$site/app.restoring" --strip-components=1
  use_database_of "$site/app.restoring"
  database_answers || fail "the database refuses the settings of the backup"

  echo "--- close"
  if [ -e "$unfinished" ]; then
    state=changed
  elif [ ! -f storage/framework/down ]; then
    state=closed
    php artisan down --retry=60 > /dev/null 2>&1 || echo "The app that is there doesn't work, so it can't be closed"
  fi
  sleep 2

  echo "--- backup of what is there now"
  make_backup back
  echo "$from" > "$unfinished"

  state=changed
  echo "--- database"
  {
    echo "set foreign_key_checks = 0;"
    sql "select concat('drop table \`', table_name, '\`;') from information_schema.tables where table_schema = database()"
  } | "$(database_tool mariadb mysql)" --defaults-extra-file="$login" "$database" 2> "$logs/restore.log" \
    || fail "the database couldn't be emptied. Details on the server, in turnlog-backups/restore.log"
  gzip -dc "$from/database.sql.gz" | "$(database_tool mariadb mysql)" --defaults-extra-file="$login" "$database" 2> "$logs/restore.log" \
    || fail "the database couldn't be put back. Details on the server, in turnlog-backups/restore.log"

  echo "--- app"
  mkdir -p "$site/app.restoring/storage/logs"
  if [ -d "$app/storage/logs" ]; then
    cp -a "$app/storage/logs/." "$site/app.restoring/storage/logs/"
  fi
  mv "$app" "$site/app.replaced"
  mv "$site/app.restoring" "$app"
  cd "$app"

  echo "--- count"
  compare_records "$from"

  echo "--- open"
  php artisan up
  rm "$unfinished"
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
