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
break_dump() {
  dump_tool=$(readlink -f /usr/bin/mariadb-dump)
  mv "$dump_tool" /tmp/dump-tool
  printf '#!/bin/sh\nexit 1\n' > "$dump_tool"
  chmod +x "$dump_tool"
}
repair_dump() { mv /tmp/dump-tool "$dump_tool"; }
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
  git -C "$app" checkout --quiet composer.lock
  untouched_and_open
}

a_full_disk_stops_before_any_change() {
  ln -s /small "$backups"
  run
  expect "refuses" refused
  untouched_and_open
  expect "says why" says "free space"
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

lose_a_record() {
  push_migration 'Illuminate\Support\Facades\DB::table("wishlist_items")->limit(1)->delete();'
  run
  expect "fails" refused
}

a_second_update_after_a_failed_one_is_refused() {
  lose_a_record
  run check
  expect "check refuses too" refused
  expect "check says how to go back" says "./deploy.sh back"
  run
  expect "refuses" refused
  expect "says how to go back" says "./deploy.sh back"
  expect "made no second backup" backup_count update 1
  closed
  works_again_as_before
  run
  expect "can't be tricked by the old failure" says "the number of records changed"
}

a_second_update_never_opens_a_failed_one() {
  lose_a_record
  break_dump
  run
  repair_dump
  expect "refuses" refused
  closed
  works_again_as_before
}

an_unfinished_backup_never_blocks_the_way_back() {
  run
  expect "updates" succeeded
  break_dump
  run
  repair_dump
  expect "fails" refused
  expect "is open" answers 401 /api/v1/profile
  expect "leaves no part of a backup" backup_count update 1
  expect "cleans up" test ! -e "$backups/making"
  works_again_as_before
}

a_lost_picture_keeps_it_closed() {
  push_migration 'unlink(storage_path("app/private/profile-pictures/1/a.jpg"));'
  run
  expect "fails" refused
  expect "names what is missing" says pictures
  closed
  works_again_as_before
}

a_lost_play_keeps_it_closed() {
  run
  expect "updates" succeeded
  sql "insert into plays (collection_item_id, idempotency_key, played_at) select id, uuid(), now() from collection_items limit 5"
  push_migration 'Illuminate\Support\Facades\DB::table("plays")->limit(1)->delete();'
  run
  expect "fails" refused
  expect "names what is missing" says plays
  closed
  run back <<< "go back"
  expect "goes back" succeeded
  expect "has every play" test "$(sql 'select count(*) from plays')" = 5
}

a_new_file_that_is_in_the_way_is_refused() {
  echo mine > "$app/phpunit.mariadb.xml"
  run check
  expect "check names it" says phpunit.mariadb.xml
  run
  expect "refuses" refused
  expect "keeps it" grep -q mine "$app/phpunit.mariadb.xml"
  rm "$app/phpunit.mariadb.xml"
  untouched_and_open
}

settings_for_another_database_are_refused() {
  local change
  for change in '/^DB_CONNECTION/d' 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' '$a DB_URL=mysql://else:where@example.com/other'; do
    cp /srv/app/.env "$app/.env"
    sed -i "$change" "$app/.env"
    run check
    expect "check refuses $change" refused
    expect "names the setting" says DB_
    run
    expect "refuses $change" refused
    expect "made no backup" test ! -e "$backups"
  done
  cp -p /srv/app/.env "$app/.env"
  untouched_and_open
}

settings_of_the_database_are_never_shown() {
  local name
  for name in DB_PASSWORD DB_DATABASE DB_USERNAME; do
    cp /srv/app/.env "$app/.env"
    sed -i -e "s/^$name=.*/$name=/" -e 's/^DISCOGS_TOKEN=.*/DISCOGS_TOKEN=/' "$app/.env"
    run check
    expect "refuses without $name" refused
    expect "names $name" says "$name is missing"
    expect "names the others too" says "DISCOGS_TOKEN is missing"
    expect "doesn't show the login" says_not "'turnlog'"
  done
  cp /srv/app/.env "$app/.env"
  sed -i 's/^DB_PASSWORD=.*/DB_PASSWORD=secret-wrong/' "$app/.env"
  run check
  expect "refuses a wrong password" refused
  expect "says so" says "the database refuses"
  expect "doesn't show the login" says_not "'turnlog'"
  expect "shows no secret" says_no_secret
}

a_failed_database_change_shows_no_record() {
  push_migration 'Illuminate\Support\Facades\DB::table("nothing")->insert(["email" => "someone@example.com"]);'
  run
  expect "fails" refused
  expect "shows no secret" says_no_secret
  expect "says where the details are" says migrate.log
  expect "has the details there" grep -q someone@example.com "$backups/migrate.log"
  expect "keeps them private" is_private
}

back_on_a_full_disk_leaves_a_working_api_open() {
  run
  expect "updates" succeeded
  break_dump
  run back <<< "go back"
  repair_dump
  expect "refuses" refused
  expect "is open" answers 401 /api/v1/profile
  expect "still runs the new code" runs_new
  works_again_as_before
}

back_that_stops_while_it_restores() {
  run
  expect "updates" succeeded
  # Answers questions, and fails when it gets a whole backup.
  client=$(readlink -f /usr/bin/mariadb)
  mv "$client" /tmp/client
  printf '#!/bin/bash\n[[ "$*" == *--execute* ]] && exec /tmp/client "$@"\nhead -c 3000 | /tmp/client "$@"\nexit 1\n' > "$client"
  chmod +x "$client"
  run back <<< "go back"
  mv /tmp/client "$client"
  expect "fails" refused
  closed
  run
  expect "refuses an update" refused
  works_again_as_before
}

back_from_an_app_that_does_not_work() {
  run
  expect "updates" succeeded
  echo '<?php broken(' > "$app/bootstrap/app.php"
  works_again_as_before
}

# Runs the server's script with a reader that goes away after the first line.
run_and_lose_the_connection() {
  (cd "$HOME" && bash -s -- "$1" < /work/update-production.sh 2>&1 | head -n 1 > /dev/null) || true
  wait_for_the_other
}

wait_for_the_other() {
  for _ in $(seq 300); do
    flock --nonblock "$HOME/.turnlog-update.lock" true && return
    sleep 0.1
  done
}

a_lost_connection_stops_nothing() {
  run_and_lose_the_connection update
  expect "runs the new code" runs_new
  expect "is open" answers 401 /api/v1/profile
  expect "has finished" test ! -e "$backups/unfinished"
  run check
  expect "check says how it ended" says "Updated to"
  run_and_lose_the_connection back
  untouched_and_open
}

# Makes the database's tool slow when it gets a whole backup.
slow_restore() {
  client=$(readlink -f /usr/bin/mariadb)
  mv "$client" /tmp/client
  printf '#!/bin/bash\n[[ "$*" == *--execute* ]] || { touch /tmp/restoring; sleep 3; }\nexec /tmp/client "$@"\n' > "$client"
  chmod +x "$client"
}

a_refused_command_never_disturbs_the_one_that_runs() {
  run
  expect "updates" succeeded
  slow_restore
  rm -f /tmp/restoring
  /work/deploy.sh back <<< "go back" > /tmp/back.txt 2>&1 &
  local running=$!
  for _ in $(seq 200); do [ -e /tmp/restoring ] && break; sleep 0.1; done
  for command in check "" ; do
    run $command
    expect "refuses" refused
    expect "says why" says "another update is running"
  done
  status=0
  wait $running || status=$?
  output=$(cat /tmp/back.txt)
  mv /tmp/client "$client"
  expect "the first one finishes" succeeded
  untouched_and_open
}

a_badly_typed_setting_is_named_and_never_shown() {
  local line
  for line in 'MAIL_PASSWORD=zebra walnut mango' 'MAIL_PASSWORD="zebra walnut' 'MAIL_PASSWORD="zebra\walnut"' 'DB_PASSWORD=zebra walnut'; do
    cp /srv/app/.env "$app/.env"
    sed -i "/^${line%%=*}=/d" "$app/.env"
    sed -i "5i ${line//\\/\\\\}" "$app/.env"
    for command in check ""; do
      run $command
      expect "refuses $line" refused
      expect "names it: $line" says "${line%%=*} isn't typed correctly"
      expect "never shows it: $line" bash -c '! grep -qE "zebra|walnut|mango" <<< "$1"' _ "$output"
    done
  done
  cp -p /srv/app/.env "$app/.env"
  untouched_and_open
}

a_line_without_a_name_is_never_shown() {
  echo 'zebra walnut' >> "$app/.env"
  run check
  expect "refuses" refused
  expect "says which line" says "line $(wc -l < "$app/.env") of .env"
  expect "never shows it" says_not zebra
}

a_file_where_a_folder_comes_is_refused() {
  rm -rf "$app/tests/Deploy" "$app/app/Exceptions/Identity"
  push_commit 'mkdir -p public/one/two && echo new > public/one/two/three.txt && echo new > public/four'
  echo mine > "$app/public/one"
  mkdir "$app/public/four"
  echo mine > "$app/public/four/mine.txt"
  run check
  expect "check refuses" refused
  expect "names the file" says public/one
  expect "names the folder" says public/four
  run
  expect "refuses" refused
  rm -r "$app/public/one" "$app/public/four"
  untouched_and_open
}

a_full_disk_stops_the_way_back_before_it_starts() {
  run
  expect "updates" succeeded
  mv "$backups" /tmp/backups
  ln -s /small "$backups"
  ln -s /tmp/backups/*-update "$backups/"
  run back <<< "go back"
  expect "refuses" refused
  expect "says why" says "free space"
  expect "still runs the new code" runs_new
  expect "is open" answers 401 /api/v1/profile
  rm -rf "$backups" /small/*
  mv /tmp/backups "$backups"
  works_again_as_before
}

another_database_is_refused() {
  mariadb --user=root -e "create database if not exists other; grant all on other.* to turnlog@localhost"
  mariadb --user=root other < /srv/before.sql
  sed -i 's/^DB_DATABASE=.*/DB_DATABASE=other/' "$app/.env"
  run check
  expect "check refuses" refused
  expect "says why" says "DB_DATABASE isn't the database that the website uses"
  run
  expect "refuses" refused
  cp -p /srv/app/.env "$app/.env"
  untouched_and_open
}

a_missing_lock_tool_is_named() {
  mv /usr/bin/flock /tmp/flock
  run check
  mv /tmp/flock /usr/bin/flock
  expect "refuses" refused
  expect "names it" says "needs flock"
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
  expect "keeps the newest" bash -c "[ -s $backups/\$(ls $backups | grep update\$ | tail -1)/database.sql.gz ]"
}

start_database
build_server
for name in check_reads_and_changes_nothing check_names_the_settings_that_are_missing update_keeps_every_record \
  back_after_a_good_update back_needs_the_right_answer back_needs_a_backup back_refuses_a_broken_backup settings_of_qa_are_refused \
  settings_that_cannot_be_read_are_refused back_after_an_interrupted_back a_missing_tool_is_refused \
  a_second_update_after_a_failed_one_is_refused a_second_update_never_opens_a_failed_one \
  an_unfinished_backup_never_blocks_the_way_back a_lost_picture_keeps_it_closed a_lost_play_keeps_it_closed \
  a_new_file_that_is_in_the_way_is_refused settings_for_another_database_are_refused \
  settings_of_the_database_are_never_shown a_failed_database_change_shows_no_record \
  back_on_a_full_disk_leaves_a_working_api_open back_from_an_app_that_does_not_work back_that_stops_while_it_restores \
  a_lost_connection_stops_nothing a_missing_lock_tool_is_named a_refused_command_never_disturbs_the_one_that_runs \
  a_badly_typed_setting_is_named_and_never_shown a_line_without_a_name_is_never_shown a_file_where_a_folder_comes_is_refused \
  a_full_disk_stops_the_way_back_before_it_starts another_database_is_refused \
  a_changed_file_is_refused a_full_disk_stops_before_any_change a_database_change_that_stops_halfway a_lost_record_keeps_it_closed \
  packages_that_fail two_at_once_are_refused only_three_backups_are_kept; do
  rehearse $name
done

if [ "$failures" != 0 ]; then
  echo "$failures checks failed"
  exit 1
fi
echo "Every rehearsal passed"
