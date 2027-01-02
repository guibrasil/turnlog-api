<h1 align="center">Turnlog API</h1>

<p align="center">
  The backend of Turnlog, an app for logging a vinyl collection, keeping a wishlist and looking up records.
</p>

<p align="center">
  <a href="https://github.com/guibrasil/turnlog-api/actions/workflows/ci.yml"><img src="https://github.com/guibrasil/turnlog-api/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.3 or later">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/tests-Pest-F28D1A" alt="Tested with Pest">
</p>

The API stores each account's collection and wishlist, signs people in and makes every request to [Discogs](https://www.discogs.com/developers). The Turnlog app for iPhone and iPad uses it.

**Status:** in development. The app isn't public yet.

## Features

- **Sign-in without passwords:** a 6-digit email code, Apple or Google
- **Vinyl search:** by words or barcode, with the caller's own records marked in the results
- **Collection and wishlist:** sorting, search, pages and moves between the two lists
- **Plays:** when each record was played, with Undo. A repeated request never saves two
- **Export:** the whole collection as a CSV file, protected against spreadsheet formulas
- **Stats:** totals, decades and genres, ready to show
- **Highlights:** a weekly pick, memories and monthly recaps, chosen once so that every device shows the same
- **What to play:** five records that suit the mood, the weather and the time of day, each with its reasons
- **Profile picture:** kept as a small square copy without the photo's place or camera details, and opened only by its owner
- **Account deletion:** removes the account, its picture and its personal data, and revokes Sign in with Apple
- **One error format:** stable codes that an app can translate

## Tech stack

| Area | Used |
|---|---|
| Language and framework | PHP 8.3, Laravel 13 |
| Authentication | Laravel Sanctum tokens; `firebase/php-jwt` checks Apple and Google tokens |
| Database | SQLite for development, MariaDB on the servers, and both for the tests |
| Album data | Discogs API, with replies cached for one hour |
| Tests and style | Pest and Laravel Pint |
| CI | GitHub Actions, on every pull request and on `main` |

## Architecture

```mermaid
flowchart LR
    R[Route] --> Q["Form Request<br>validates"]
    Q --> C["Controller<br>delegates"]
    C --> S["Service<br>does the work"]
    C --> O["API Resource<br>shapes the answer"]
    S --> M[(Database)]
    S --> D["DiscogsClient<br>with a cache"]
    D --> X[Discogs]
```

| Folder | Holds |
|---|---|
| `app/Http` | Controllers, validation and answers. No business logic |
| `app/Services` | What the API does: lists, search, sign-in, stats, account deletion |
| `app/Discogs` | Everything about Discogs, behind the `DiscogsClient` interface, so tests can use a fake |
| `app/Identity` | Checks of Apple and Google sign-ins, also behind interfaces |
| `app/Exceptions` | The errors, and the one format they're sent in |

## Getting started

You need PHP 8.3 or later with SQLite, GD and EXIF, and [Composer](https://getcomposer.org).

```bash
git clone https://github.com/guibrasil/turnlog-api.git
cd turnlog-api
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

The API is now at `http://localhost:8000/api/v1`, and `http://localhost:8000/up` shows whether it's running.

### Settings

Type these into `.env`, which Git ignores. Never commit a key.

| Setting | Needed for |
|---|---|
| `DISCOGS_TOKEN` | Search, barcodes and album details. Create a personal token in your Discogs developer settings |
| `MAIL_*` | Sign-in codes. The defaults send to a mail catcher on your computer, such as [Mailpit](https://mailpit.axllent.org) |
| `APPLE_*` | Sign in with Apple |
| `GOOGLE_CLIENT_IDS` | Sign in with Google. Separate several with commas |
| `APP_REVIEW_EMAIL`, `APP_REVIEW_CODE` | One address with a fixed code, for App Review. Off unless both are set |

## Endpoints

Every path starts with `/api/v1`. Send `Accept: application/json` and, where a token is needed, `Authorization: Bearer <token>`.

| Method | Path | Does | Token |
|---|---|---|---|
| POST | `/auth/email-codes` | Emails a sign-in code | |
| POST | `/auth/email-codes/verify` | Signs in with the code | |
| POST | `/auth/apple` | Signs in with Apple | |
| POST | `/auth/google` | Signs in with Google | |
| POST | `/auth/apple/notifications` | Receives account changes from Apple's servers | |
| POST | `/auth/logout` | Signs out | Yes |
| GET | `/profile` | The account and its totals | Yes |
| PATCH | `/profile` | Changes the name | Yes |
| DELETE | `/profile` | Deletes the account | Yes |
| PUT | `/profile/picture` | Saves the picture sent as the body, a JPEG or PNG | Yes |
| GET | `/profile/picture/{version}` | The picture, at the profile's `picture_url` | Yes |
| DELETE | `/profile/picture` | Removes the picture | Yes |
| GET | `/profile/stats` | Totals, decades and genres | Yes |
| GET | `/releases/search?q=` | Searches vinyl releases | Yes |
| GET | `/releases/barcode/{barcode}` | Finds releases by barcode | Yes |
| GET | `/releases/{discogsId}` | Album details and tracklist by side | Yes |
| GET | `/collection` | The collection | Yes |
| GET | `/collection/export` | The whole collection as a CSV file | Yes |
| GET | `/collection/highlights` | Weekly picks, memories, recaps and the newest records | Yes |
| POST | `/collection/items` | Adds a release, or moves it from the wishlist | Yes |
| DELETE | `/collection/items/{item}` | Removes a record and its plays | Yes |
| POST | `/collection/items/{item}/plays` | Saves that the record is being played now | Yes |
| DELETE | `/collection/items/{item}/plays/{play}` | Removes one play | Yes |
| POST | `/suggestions` | Suggests what to play from the collection | Yes |
| GET | `/wishlist` | The wishlist | Yes |
| POST | `/wishlist/items` | Adds a release, or moves it from the collection | Yes |
| DELETE | `/wishlist/items/{item}` | Removes a record | Yes |

`/collection` and `/wishlist` accept `sort` (`added_at`, `artist`, `title` or `year`), `order` (`asc` or `desc`), `q` and `page`, with 50 records a page.

`/collection/export` accepts `time_zone`, such as `America/Sao_Paulo`, for the dates in the file. The default is UTC.

`/collection/highlights` accepts `time_zone` too, and its days, weeks and months are those of that zone. It returns:

- `weekly_picks`: a record for this week and the next three. Weeks start on Monday. A pick is saved, so it stays the same all week, and no record repeats until all have been picked
- `memories`: the records added exactly one year before today and each of the next 29 days, at most three a day
- `last_month` and `this_month`: how many records were added, and the genre of more than half of them
- `recently_added`: the four newest records

Saving a play needs an `idempotency_key`, a UUID that the app makes for each play. Sending the same key again for the same record returns the first play with 200 instead of 201, so an app can safely try again. The answer has the play's `id`, `played_at` and `duration_seconds`: the total of the album's track lengths, or `null` when any of them is missing or unclear.

`/suggestions` accepts these fields, all optional. Nothing is guessed when one is missing, and nothing is saved:

| Field | Values |
|---|---|
| `mood` | `relax`, `focus`, `dance` or `dinner` |
| `weather` | `clear`, `cloudy`, `rain`, `storm` or `snow`. The app chooses the nearest |
| `season` | `spring`, `summer`, `autumn` or `winter`, where the collector is |
| `local_date`, `local_time` | `2026-12-30` and `20:30`, always in 24 hours |
| `exclude_item_ids` | Up to 1,000 records not to suggest |

It returns up to five `suggestions`, best first, and `has_more`. The mood counts most, then how long ago a record was played, then the weather and time, and last the season and day. The fifth is a surprise. Christmas records come only in December. The styles that suit each moment are in `config/suggestions.php`.

Each suggestion has its `item` and its `reasons`, most important first. The list can be empty. An app should ignore a code it doesn't know:

| Code | Also has |
|---|---|
| `mood` | `mood`, `sound` |
| `no_plays_logged` | `added_at` |
| `not_played_since` | `played_at`, at least 30 days ago |
| `weather_and_time` | `weather`, `time_of_day`, `sound` |
| `weather` | `weather`, `sound` |
| `time_of_day` | `time_of_day`, `sound` |
| `season` | `season`, `sound` |
| `christmas` | |
| `day_of_week` | `day`, `sound` |

`sound` is the Discogs style, or genre, behind the reason.

The [Postman collection](postman/TurnLog.postman_collection.json) has these requests ready to run. Use it with the [local environment](postman/TurnLog-Local.postman_environment.json).

### Example

```bash
curl -X POST http://localhost:8000/api/v1/collection/items \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d discogs_id=249504
```

```json
{
  "data": {
    "id": 1,
    "added_at": "2026-12-30T12:00:00Z",
    "section": "",
    "release": {
      "id": 249504,
      "title": "…",
      "artist": "…",
      "year": 1987
    }
  }
}
```

The release is shortened here. It also has the label, catalog number, country, format, genres, styles and cover.

### Errors

Every error has the same shape. Use `code` in an app, because a published code never changes:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Some of the information is not valid.",
    "fields": { "discogs_id": ["The discogs id field is required."] }
  }
}
```

| Status | Codes |
|---|---|
| 400 | `bad_request` |
| 401 | `unauthenticated` |
| 403 | `forbidden` |
| 404 | `not_found` |
| 413 | `file_too_large` |
| 422 | `validation_failed`, `code_invalid`, `code_expired`, `code_attempts_exceeded`, `identity_token_invalid`, `email_not_verified`, `image_not_supported` |
| 429 | `too_many_requests` |
| 500 | `server_error` |
| 502 | `discogs_unavailable`, `sign_in_unavailable` |

### Limits

| Requests | Limit |
|---|---|
| With a token | 60 a minute for each account |
| Exporting the collection | 5 a minute for each account |
| Changing the profile picture | 5 a minute and 30 a day for each account, up to 5 MB and 16.8 million pixels |
| Signing in | 10 a minute for each IP address |
| Asking for an email code | One every 30 seconds, 5 an hour and 10 a day for each email address |

## Security

- Email codes last 10 minutes, allow 5 tries and are saved only as a keyed hash.
- Asking for a code never reveals whether an account exists.
- Tokens stop working after 180 days without use.
- Apple refresh tokens are encrypted in the database.
- A profile picture opens only with its owner's token, and never keeps the original file.
- Error answers use fixed messages, so they never show internal details.

## Tests

```bash
php artisan test
```

```bash
./vendor/bin/pint --test
```

These use SQLite in memory and take seconds. One more command runs every test on the servers' version of MariaDB:

```bash
composer test:mariadb
```

It also checks that requests arriving at the same moment never lose or repeat anything, and never fail. Each pair runs in every order, in separate processes. It takes about three minutes, in a container that is deleted at the end.

It needs Docker. On a Mac, [Colima](https://github.com/abiosoft/colima) is enough:

```bash
brew install colima docker
```

```bash
colima start
```

To run only some of the tests, add what Pest accepts after `--`:

```bash
composer test:mariadb -- --filter="Got it"
```

To measure search and suggestions with 1,000, 5,000 and 20,000 invented records:

```bash
composer test:mariadb -- tests/Speed
```

CI runs everything except the measurements, on every pull request and on `main`.

`colima stop` ends Docker. To remove it all, run `colima delete --data`, then `brew uninstall colima docker lima`.

## Deployment

`deploy-qa.sh` updates the QA server and `deploy.sh` the production server, over SSH. Each installs the dependencies, runs the migrations and caches the settings.

Production has three commands:

| Command | Does |
|---|---|
| `./deploy.sh check` | Shows the version, the records and the names of settings that are missing. Changes nothing |
| `./deploy.sh` | Makes a backup, closes the API, updates it to `main`, counts the records and opens it again |
| `./deploy.sh back` | Puts the last backup back. What was saved since then is lost |

An update that fails halfway leaves the API closed until `./deploy.sh back`. No other update can start until then. If the connection is lost, the work goes on, and `./deploy.sh check` shows how it ended. The server keeps the backups of the last 3 updates, and of what the last 3 `back` replaced, in `turnlog-backups`, a private folder outside the website. They hold personal data, so delete them when they are no longer needed.

To rehearse all of it, with failures, on a pretend server in Docker:

```bash
bin/test-deploy
```

It keeps an image and the downloaded packages. To remove them: `docker rmi turnlog-test-deploy` and `docker volume rm turnlog-test-deploy-composer`.

Each server's PHP needs the `gd` and `exif` extensions, and a `post_max_size` above 5 MB.

Profile pictures are files in `storage/app/private/profile-pictures`. A deploy never touches them, but `git clean -fdx` or a new clone would delete them, so copy that folder first when moving a server.

Each server also needs an hourly cron job, which tries again to revoke the Apple sign-ins of deleted accounts:

```bash
php artisan apple:revoke-pending
```

And a daily one, just after midnight UTC, which deletes error logs that are 14 days old, because a log can contain an email address:

```bash
php artisan logs:delete-old
```

Set `LOG_STACK=daily` in each server's `.env`, so that errors go to one file a day. After changing `.env`, run `php artisan optimize` to cache the settings again.

## Contributing

Branch from `main` and open a pull request with tests. The conventions are in [CLAUDE.md](CLAUDE.md).

## License

This repository has no open-source license. All rights reserved.

Album information comes from Discogs. Turnlog isn't affiliated with or endorsed by Discogs.
