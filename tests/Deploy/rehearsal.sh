#!/usr/bin/env bash
#
# Runs inside the container of bin/test-deploy.

set -euo pipefail

only=${1:-}
site=$HOME/domains/turnlog-api.guibrasilmed.com
app=$site/app
backups=$HOME/turnlog-backups
secret='p"a\s$s #1'
# What production ran on 2026-12-28: the first version, with the packages of a later one.
old_code=833120a
old_packages=1224d45

export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_AUDIT=1 GIT_CONFIG_GLOBAL=/root/.gitconfig
git config --global --add safe.directory '*'
git config --global user.name Rehearsal
git config --global user.email rehearsal@example.com
git config --global init.defaultBranch main

# --- A pretend server ---------------------------------------------------------

# deploy.sh reaches "hostinger" with ssh. Here that is this container.
mkdir -p /pretend
cat > /pretend/ssh <<'SSH'
#!/usr/bin/env bash
[ "$1" = hostinger ] || { echo "ssh to $1?" >&2; exit 255; }
shift
cd ~ && exec bash -c "$*"
SSH
chmod +x /pretend/ssh
export PATH=/pretend:$PATH

start_database() {
  MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 docker-entrypoint.sh mariadbd --transaction-isolation=READ-COMMITTED --character-set-server=utf8mb4 \
    --collation-server=utf8mb4_unicode_ci > /tmp/mariadb.log 2>&1 &
  for _ in $(seq 60); do
    healthcheck.sh --connect --innodb_initialized > /dev/null 2>&1 && return
    sleep 1
  done
  tail /tmp/mariadb.log
  exit 1
}

sql() { mariadb --user=root turnlog --batch --skip-column-names --execute="$1"; }

write_settings() {
  cat > "$app/.env" <<ENV
APP_NAME=TurnLog
APP_ENV=production
APP_KEY=base64:2fl+Ikyw9e5FmJUMm3JpZbxcHRHIFVVTYWqZFTi7bfA=
APP_DEBUG=false
APP_URL=https://turnlog-api.guibrasilmed.com
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=error
DB_CONNECTION=mysql
DB_HOST=localhost
DB_DATABASE=turnlog
DB_USERNAME=turnlog
DB_PASSWORD='$secret'
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
CACHE_STORE=file
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=secret-user
MAIL_PASSWORD=secret-mail
MAIL_FROM_ADDRESS=no-reply@mail.example.com
APPLE_CLIENT_ID=com.guibrasil.turnlog
APPLE_TEAM_ID=secret-team
APPLE_KEY_ID=secret-key-id
APPLE_PRIVATE_KEY=secret-key
GOOGLE_CLIENT_IDS=secret-google
DISCOGS_TOKEN=secret-discogs
ENV
}

add_records() {
  sql "
    insert into users (name, email, password, created_at) select concat('Collector ', seq), concat('Person', seq, '@Example.com'), 'old-hash', now() from seq_1_to_50;
    insert into users (name, email, password) values ('Zoë', 'zoë@example.com', 'old-hash');
    insert into collections (user_id) select id from users;
    insert into wishlists (user_id) select id from users;
    insert into releases (discogs_id, title, artist, year, raw) select seq, 'Début \"100%\" 🎉', 'Björk', 0, '{\"labels\":[{\"name\":\"One\"}],\"genres\":[\"Rock\"]}' from seq_1_to_1000;
    insert into collection_items (collection_id, release_id, created_at) select c.id, r.id, now() from collections c join releases r on r.id % 50 = c.id % 50;
    insert into wishlist_items (wishlist_id, release_id, created_at) select w.id, r.id, now() from wishlists w join releases r on r.id % 50 = (w.id + 1) % 50;"
}

build_server() {
  echo "Building the pretend server..."
  git clone --quiet --bare /work/code.bundle /srv/origin.git
  git -C /srv/origin.git update-ref refs/heads/main "$(git --git-dir=/srv/origin.git rev-parse HEAD)"
  git -C /srv/origin.git symbolic-ref HEAD refs/heads/main
  new_code=$(git -C /srv/origin.git rev-parse main)

  mariadb --user=root -e "create database turnlog; create user turnlog@localhost identified by 'p\"a\\\\s\$s #1'; grant all on turnlog.* to turnlog@localhost;"
  mkdir -p "$site"
  git clone --quiet /srv/origin.git "$app"
  cd "$app"
  git reset --quiet --hard $old_code
  git show $old_packages:composer.lock > composer.lock
  composer install --no-dev --no-interaction --no-scripts --quiet
  write_settings
  php artisan package:discover --quiet
  php artisan migrate --force --quiet
  add_records
  mkdir -p storage/app/private/profile-pictures/1
  echo picture > storage/app/private/profile-pictures/1/a.jpg
  php artisan optimize --quiet
  # Only the first rehearsals keep the changed file.
  git checkout --quiet composer.lock

  cp -a "$app" /srv/app
  dump > /srv/before.sql
  cd /
}

dump() { mariadb-dump --user=root --skip-dump-date --skip-extended-insert turnlog; }

reset_server() {
  cd /
  rm -rf "$app" "$site"/app.* "$backups"
  cp -a /srv/app "$app"
  mariadb --user=root -e "drop database turnlog; create database turnlog"
  mariadb --user=root turnlog < /srv/before.sql
  git -C /srv/origin.git update-ref refs/heads/main "$new_code"
}

# Adds a commit to main on the pretend GitHub.
push_commit() {
  rm -rf /tmp/work
  git clone --quiet /srv/origin.git /tmp/work
  (cd /tmp/work && eval "$1" && git add --all && git commit --quiet --message "Rehearsal" && git push --quiet origin main)
}

push_migration() {
  push_commit "printf '%s' '<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { $1 } };' > database/migrations/2099_01_01_000000_rehearsal.php"
}

# --- Checks -------------------------------------------------------------------

failures=0
output=
status=

run() {
  status=0
  output=$("/work/deploy.sh" "$@" 2>&1) || status=$?
}

fail() {
  echo "    FAILED: $1"
  echo "$output" | tail -40 | sed 's/^/      | /'
  failures=$((failures + 1))
}

expect() { # description, then a command
  local description=$1
  shift
  "$@" > /dev/null 2>&1 || fail "$description"
}

succeeded() { [ "$status" = 0 ]; }
refused() { [ "$status" != 0 ]; }
says() { grep -qF -- "$1" <<< "$output"; }
says_not() { ! says "$1"; }
says_no_secret() { ! grep -qE 'secret-|p"a|old-hash|base64:|@example|@Example' <<< "$output"; }
runs_old() { [ "$(git -C "$app" rev-parse --short=7 HEAD)" = $old_code ]; }
runs_new() { [ "$(git -C "$app" rev-parse HEAD)" = "$(git -C /srv/origin.git rev-parse main)" ]; }
same_records() { dump | cmp - /srv/before.sql; }
same_files() { diff -r --exclude=.git --exclude=logs --exclude=framework "$app" /srv/app; }
has_no_leftovers() { [ -z "$(ls -d "$site"/app.* 2> /dev/null)" ]; }
backup_count() { [ "$(find "$backups" -mindepth 1 -maxdepth 1 -type d -name "*-$1" | wc -l)" = "$2" ]; }
is_private() { [ -z "$(find "$backups" -type d -perm /077)" ]; }
# The web server itself sends these files, and may be another user than the one who updates.
website_is_readable() { [ -z "$(find "$app/public" -not -perm -o=r)" ]; }

answers() { # the status of a real request
  (cd "$app/public" && exec php -S 127.0.0.1:8099 index.php) > /dev/null 2>&1 &
  local server=$! code
  for _ in $(seq 50); do
    code=$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "http://127.0.0.1:8099$2") || true
    [ "$code" != 000 ] && break
    sleep 0.1
  done
  kill $server
  wait $server 2> /dev/null || true
  [ "$code" = "$1" ]
}

untouched_and_open() {
  expect "still runs the old code" runs_old
  expect "has the same records" same_records
  expect "has the same files" same_files
  expect "is open" answers 401 /api/profile
}

closed() { expect "is closed" answers 503 /api/v1/profile; }

works_again_as_before() {
  run back <<< "go back"
  expect "goes back" succeeded
  untouched_and_open
  expect "leaves no folders behind" has_no_leftovers
  expect "lets the web server read the files" website_is_readable
  expect "shows no secret" says_no_secret
}

rehearse() {
  local name=${1//_/ }
  [[ "$name" =~ $only ]] || return 0
  echo "--- $name ($SECONDS s)"
  reset_server
  "$1"
}

# --- Rehearsals ---------------------------------------------------------------

check_reads_and_changes_nothing() {
  run check
  expect "passes" succeeded
  expect "shows the version" says "$old_code"
  expect "shows the missing database changes" says "12 changes to make"
  expect "counts the accounts" says "51 accounts"
  expect "counts the addresses with accents" says "1 with an address that can't get a code"
  expect "shows no secret" says_no_secret
  expect "makes no backup" test ! -e "$backups"
  untouched_and_open
}

check_names_the_settings_that_are_missing() {
  sed -i -e '/^MAIL_PASSWORD/d' -e 's/^APPLE_KEY_ID=.*/APPLE_KEY_ID=/' -e 's/^DISCOGS_TOKEN=.*/DISCOGS_TOKEN=null/' \
    -e 's/^LOG_STACK=.*/LOG_STACK=single/' -e 's/^APPLE_CLIENT_ID=.*/APPLE_CLIENT_ID=com.guibrasil.turnlog.qa/' "$app/.env"
  echo >> "$app/composer.lock"
  run check
  expect "refuses" refused
  for name in MAIL_PASSWORD APPLE_KEY_ID DISCOGS_TOKEN LOG_STACK APPLE_CLIENT_ID composer.lock; do
    expect "names $name" says "$name"
  done
  expect "doesn't name a good one" says_not GOOGLE_CLIENT_IDS
  expect "shows no secret" says_no_secret
}

update_keeps_every_record() {
  push_commit 'echo new > public/new.txt'
  run
  expect "succeeds" succeeded
  expect "runs the new code" runs_new
  expect "is open" answers 401 /api/v1/profile
  expect "answers that it runs" answers 200 /up
  expect "made every database change" bash -c "cd '$app' && ! php artisan migrate:status | grep -q Pending"
  expect "keeps the accounts" test "$(sql 'select count(*) from users')" = 51
  expect "keeps the records" test "$(sql 'select count(*) from collection_items')" = "$(grep -c 'INSERT INTO `collection_items`' /srv/before.sql)"
  expect "keeps the pictures" test -f "$app/storage/app/private/profile-pictures/1/a.jpg"
  expect "keeps the settings" cmp "$app/.env" /srv/app/.env
  expect "lets the web server read the new files" website_is_readable
  expect "erased the passwords" test "$(sql 'select count(*) from users where password is not null')" = 0
  expect "made one backup" backup_count update 1
  expect "keeps the backup private" is_private
  expect "shows no secret" says_no_secret
}

back_after_a_good_update() {
  run
  expect "updates" succeeded
  works_again_as_before
  expect "has the old passwords" test "$(sql "select count(*) from users where password = 'old-hash'")" = 51
  expect "also kept what it replaced" backup_count back 1
}

back_needs_the_right_answer() {
  run
  run back <<< "yes"
  expect "refuses" refused
  expect "still runs the new code" runs_new
  expect "is open" answers 401 /api/v1/profile
}

back_needs_a_backup() {
  run back <<< "go back"
  expect "refuses" refused
  untouched_and_open
}

back_refuses_a_broken_backup() {
  run
  truncate --size=-50 "$backups"/*-update/database.sql.gz
  run back <<< "go back"
  expect "refuses" refused
  expect "still runs the new code" runs_new
  expect "keeps the accounts" test "$(sql 'select count(*) from users')" = 51
  expect "is open" answers 401 /api/v1/profile
}

settings_of_qa_are_refused() {
  sed -i -e 's/^APP_ENV=.*/APP_ENV=staging/' "$app/.env"
  run
  expect "refuses" refused
  expect "made no backup" test ! -e "$backups"
  expect "still runs the old code" runs_old
  expect "has the same records" same_records
}

a_missing_tool_is_refused() {
  mv "$(readlink -f /usr/bin/mariadb-dump)" /tmp/dump-tool
  run
  mv /tmp/dump-tool /usr/bin/mariadb-dump
  expect "refuses" refused
  expect "names it" says "needs mariadb-dump"
  untouched_and_open
}

settings_that_cannot_be_read_are_refused() {
  mv "$app/vendor/autoload.php" /tmp/autoload.php
  run
  expect "refuses" refused
  expect "made no backup" test ! -e "$backups"
  expect "has the same records" same_records
  mv /tmp/autoload.php "$app/vendor/autoload.php"
  untouched_and_open
}

back_after_an_interrupted_back() {
  run
  cp -a "$app" "$site/app.restoring"
  mv "$app" "$site/app.replaced"
  works_again_as_before
}

a_changed_file_is_refused() {
  echo >> "$app/composer.lock"
  run
  expect "refuses" refused
  expect "names it" says composer.lock
  expect "still runs the old code" runs_old
  expect "has the same records" same_records
}

a_full_disk_stops_before_any_change() {
  ln -s /small "$backups"
  run
  expect "refuses" refused
  untouched_and_open
  rm -rf "$backups" /small/*
}

a_database_change_that_stops_halfway() {
  push_migration 'Illuminate\Support\Facades\DB::table("users")->limit(5)->delete(); throw new Exception("halfway");'
  run
  expect "fails" refused
  expect "says how to go back" says "./deploy.sh back"
  closed
  works_again_as_before
}

a_lost_record_keeps_it_closed() {
  push_migration 'Illuminate\Support\Facades\DB::table("wishlist_items")->limit(1)->delete();'
  run
  expect "fails" refused
  expect "names what is missing" says wishlist_items
  closed
  works_again_as_before
}

packages_that_fail() {
  push_commit 'echo broken > composer.lock'
  run
  expect "fails" refused
  closed
  works_again_as_before
}

two_at_once_are_refused() {
  exec 8> "$HOME/.turnlog-update.lock"
  flock 8
  run
  flock -u 8
  expect "refuses" refused
  untouched_and_open
}

only_three_backups_are_kept() {
  for day in 01 02 03 04; do
    mkdir -p "$backups/2026-01-$day-000000-update"
  done
  run
  expect "succeeds" succeeded
  expect "keeps three" backup_count update 3
  expect "keeps the newest" bash -c "[ -s $backups/\$(ls $backups | tail -1)/database.sql.gz ]"
}

start_database
build_server
for name in check_reads_and_changes_nothing check_names_the_settings_that_are_missing update_keeps_every_record \
  back_after_a_good_update back_needs_the_right_answer back_needs_a_backup back_refuses_a_broken_backup settings_of_qa_are_refused \
  settings_that_cannot_be_read_are_refused back_after_an_interrupted_back a_missing_tool_is_refused \
  a_changed_file_is_refused a_full_disk_stops_before_any_change a_database_change_that_stops_halfway a_lost_record_keeps_it_closed \
  packages_that_fail two_at_once_are_refused only_three_backups_are_kept; do
  rehearse $name
done

if [ "$failures" != 0 ]; then
  echo "$failures checks failed"
  exit 1
fi
echo "Every rehearsal passed"
