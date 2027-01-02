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

locked=  # Only the command that has the lock may touch the folders it shares with others.
log_writer=
login=$(mktemp) # The database's password, for its own tools. Only this account can read it.
database=

# What a failure means:
#   unchanged   nothing has happened
#   closed      the API is closed, and nothing else has changed
#   changed     only "back" can repair it
state=unchanged

finish() {
  local code=$?
  set +e
  rm -f "$login"
  if [ -n "$locked" ]; then
    rm -rf "$backups/making" "$site/app.restoring"
  fi

  [ "$code" = 0 ] || explain_failure
  if [ -n "$log_writer" ]; then
    exec > /dev/null 2>&1
    wait "$log_writer"
  fi
}

explain_failure() {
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
trap 'exit 143' INT TERM
trap '' HUP PIPE # A lost connection stops nothing.

fail() {
  echo "error: $1" >&2
  exit 1
}

# From here, all that is shown is also saved, and the work goes on when nobody can see it any more.
start_log() {
  mkdir -p "$backups"
  chmod 700 "$backups"
  exec > >(exec tee --output-error=warn-nopipe "$logs/last.log" 9>&-) 2>&1
  log_writer=$!
}

# --- Settings -----------------------------------------------------------------

# Names the first setting that can't be read, if there is one. Takes the app's folder.
# The library's own error holds the value.
badly_typed_setting() {
  php -r '
    require "$argv[1]/vendor/autoload.php";
    $lines = preg_split("/\r\n|\n|\r/", file_get_contents("$argv[1]/.env"));
    $good = [];
    foreach (Dotenv\Parser\Lines::process($lines) as $entry) {
        if (Dotenv\Parser\EntryParser::parse($entry)->error()->isEmpty()) {
            $good += array_flip(explode("\n", $entry));
        }
    }
    foreach ($lines as $index => $line) {
        if (trim($line) === "" || trim($line)[0] === "#" || isset($good[$line])) {
            continue;
        }
        $hasName = preg_match("/^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)\s*=/", $line, $match);
        echo $hasName ? $match[1] : "line ".($index + 1)." of .env", " isn\x27t typed correctly. Does the value need quotes?\n";
        break;
    }
  ' "$1"
}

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
  database=
  local bad
  bad=$(badly_typed_setting "$1")
  [ -z "$bad" ] || return 0 # It's one of the problems.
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

# The website keeps using the settings that were saved by the last update, whatever .env says now.
# Prints yes, no, or unknown.
is_database_of_website() {
  php -r '
    require "$argv[1]/vendor/autoload.php";
    $file = "$argv[1]/bootstrap/cache/config.php";
    if (! is_file($file)) {
        exit("unknown");
    }
    $saved = (require $file)["database"];
    echo $saved["connections"][$saved["default"]]["database"] === $argv[2] ? "yes" : "no";
  ' "$app" "$database"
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

# --- Space --------------------------------------------------------------------

# In KB, before they are made smaller.
size_of_app() {
  du -sk --exclude="$app/storage/logs" "$app" | cut -f1
}

size_of_backup() {
  echo $(($(size_of_app) + $(sql "select coalesce(ceil(sum(data_length + index_length) / 1024), 0) from information_schema.tables where table_schema = database()")))
}

free_space() {
  df -Pk "$([ -d "$backups" ] && echo "$backups" || echo "$HOME")/" | awk 'NR == 2 { print $4 }'
}

# The account can have a limit that only shows when something is written. Takes a new folder and a size.
try_space() {
  mkdir -p "$1"
  head -c "$2K" /dev/zero > "$1/room" 2> /dev/null || fail "the server needs $(($2 / 1024 + 1)) MB more free space"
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

# Files that Git doesn't know, where the update has a file or a folder. The other way round too.
files_in_the_way() {
  awk '
    function parents(path, found,    count) {
      while (sub("/[^/]*$", "", path)) found[++count] = path
      return count
    }
    FILENAME == ARGV[1] {
      new[$0]
      for (i = parents($0, found); i > 0; i--) folder[found[i]]
      next
    }
    {
      blocked = ($0 in new) || ($0 in folder)
      for (i = parents($0, found); i > 0; i--) blocked = blocked || (found[i] in new)
      if (blocked) print $0 " is on the server, and the update has another one"
    }
  ' <(git -C "$app" ls-tree -r --name-only origin/main) <(git -C "$app" ls-files --others)
}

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

  local bad
  bad=$(badly_typed_setting "$app")
  if [ -n "$bad" ]; then
    echo "$bad"
  else
    wrong_settings "$app"
    if ! database_answers; then
      echo "the database refuses the DB_ settings"
    else
      if [ "$(is_database_of_website)" = no ]; then
        echo "DB_DATABASE isn't the database that the website uses"
      fi
      local needed
      needed=$(size_of_backup)
      if [ "$(free_space)" -lt "$needed" ]; then
        echo "the server needs $((needed / 1024 + 1)) MB of free space"
      fi
    fi
  fi

  git -C "$app" status --porcelain --untracked-files=no | sed 's/^.. \(.*\)/\1 was changed on the server/'
  files_in_the_way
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
  locked=yes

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
    echo "  The website uses this database: $(is_database_of_website)"
    echo "  $(sql "select count(*) from users where email <> convert(email using ascii)") with an address that can't get a code"
  fi
  echo "Size: $(du -sh "$app" | cut -f1). Free: $(df -Ph "$HOME" | awk 'NR == 2 { print $4 }'), which may not be this account's limit"
  echo "Backups: $(list_backups update | wc -l | tr -d ' ')"
  if [ -s "$logs/last.log" ]; then
    echo "Last time: $(tail -n 1 "$logs/last.log")"
  fi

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
  try_space "$backups/making" "$(size_of_backup)"
  rm -rf "$backups/making"

  start_log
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
  try_space "$site/app.restoring" "$(size_of_app)"
  try_space "$backups/making" "$(($(size_of_app) + $(gzip -dc "$from/database.sql.gz" | wc -c) / 1024))"
  rm -r "$site/app.restoring/room" "$backups/making"
  tar -xpzf "$from/app.tar.gz" -C "$site/app.restoring" --strip-components=1
  use_database_of "$site/app.restoring"
  database_answers || fail "the database refuses the settings of the backup"

  start_log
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
