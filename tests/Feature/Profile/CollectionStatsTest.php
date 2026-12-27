<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\DB;

const STATS_URL = '/api/v1/profile/stats';

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** @param list<string>|null $genres */
function collect_record(User $user, ?int $year = null, ?array $genres = null): void
{
    CollectionItem::factory()->create([
        'collection_id' => Collection::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])->id,
        'release_id' => Release::factory()->create(['year' => $year, 'genres' => $genres])->id,
    ]);
}

/** @param list<string>|null $genres */
function wish_for_record(User $user, ?int $year = null, ?array $genres = null): void
{
    WishlistItem::factory()->create([
        'wishlist_id' => Wishlist::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])->id,
        'release_id' => Release::factory()->create(['year' => $year, 'genres' => $genres])->id,
    ]);
}

it('returns the totals, decades and genres of the collection', function (): void {
    collect_record($this->user, 1977, ['Rock']);
    collect_record($this->user, 1959, ['Jazz']);
    collect_record($this->user, 1973, ['Rock', 'Electronic']);
    collect_record($this->user, 1979, ['Rock', 'Jazz']);
    wish_for_record($this->user, 1991, ['Hip Hop']);
    wish_for_record($this->user, 1971, ['Rock']);

    $this->getJson(STATS_URL)
        ->assertOk()
        ->assertExactJson(['data' => [
            'collection_count' => 4,
            'wishlist_count' => 2,
            'decades' => [
                ['decade' => 1950, 'count' => 1],
                ['decade' => 1970, 'count' => 3],
            ],
            'genres' => [
                ['name' => 'Rock', 'count' => 3],
                ['name' => 'Jazz', 'count' => 2],
                ['name' => 'Electronic', 'count' => 1],
            ],
        ]]);
});

it('puts the first and last year of a decade in the same decade', function (): void {
    foreach ([1980, 1970, 1969, 1979, 2000] as $year) {
        collect_record($this->user, $year);
    }

    $this->getJson(STATS_URL)->assertOk()->assertJsonPath('data.decades', [
        ['decade' => 1960, 'count' => 1],
        ['decade' => 1970, 'count' => 2],
        ['decade' => 1980, 'count' => 1],
        ['decade' => 2000, 'count' => 1],
    ]);
});

it('returns the five most common genres, and settles ties alphabetically', function (): void {
    collect_record($this->user, genres: ['Reggae', 'Pop', 'Latin', 'Funk / Soul', 'Blues', 'Rock']);
    collect_record($this->user, genres: ['Rock', 'Reggae']);
    collect_record($this->user, genres: ['Rock']);

    $this->getJson(STATS_URL)->assertOk()->assertJsonPath('data.genres', [
        ['name' => 'Rock', 'count' => 3],
        ['name' => 'Reggae', 'count' => 2],
        ['name' => 'Blues', 'count' => 1],
        ['name' => 'Funk / Soul', 'count' => 1],
        ['name' => 'Latin', 'count' => 1],
    ]);
});

it('counts a genre repeated in one record once', function (): void {
    collect_record($this->user, genres: ['Rock', 'Rock']);

    $this->getJson(STATS_URL)->assertOk()
        ->assertJsonPath('data.genres', [['name' => 'Rock', 'count' => 1]]);
});

it('returns zeros and empty lists without any records', function (bool $hasLists): void {
    if ($hasLists) {
        Collection::factory()->create(['user_id' => $this->user->id]);
        Wishlist::factory()->create(['user_id' => $this->user->id]);
    }

    $this->getJson(STATS_URL)->assertOk()->assertExactJson(['data' => [
        'collection_count' => 0,
        'wishlist_count' => 0,
        'decades' => [],
        'genres' => [],
    ]]);
})->with(['lists never opened' => false, 'empty lists' => true]);

it('leaves the wishlist out of decades and genres', function (): void {
    wish_for_record($this->user, 1971, ['Rock']);

    $this->getJson(STATS_URL)->assertOk()->assertExactJson(['data' => [
        'collection_count' => 0,
        'wishlist_count' => 1,
        'decades' => [],
        'genres' => [],
    ]]);
});

it('counts records with no year or genre in the total only', function (?array $genres): void {
    collect_record($this->user, null, $genres);
    collect_record($this->user, 1984, ['Pop']);

    $this->getJson(STATS_URL)->assertOk()->assertExactJson(['data' => [
        'collection_count' => 2,
        'wishlist_count' => 0,
        'decades' => [['decade' => 1980, 'count' => 1]],
        'genres' => [['name' => 'Pop', 'count' => 1]],
    ]]);
})->with(['null genres' => [null], 'empty genres' => [[]]]);

it('never counts the records of another collector', function (): void {
    $other = User::factory()->create();
    collect_record($other, 1965, ['Jazz']);
    collect_record($other, 1965, ['Jazz']);
    wish_for_record($other, 1965, ['Jazz']);
    collect_record($this->user, 1984, ['Pop']);

    $this->getJson(STATS_URL)->assertOk()->assertExactJson(['data' => [
        'collection_count' => 1,
        'wishlist_count' => 0,
        'decades' => [['decade' => 1980, 'count' => 1]],
        'genres' => [['name' => 'Pop', 'count' => 1]],
    ]]);
});

it('needs the same number of queries for any collection size', function (): void {
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(STATS_URL)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    collect_record($this->user, 1984, ['Pop']);
    $small = $queries();

    foreach (range(1, 20) as $ignored) {
        collect_record($this->user, 1984, ['Pop']);
    }

    expect($queries())->toBe($small);
});

it('requires authentication', function (): void {
    $this->app['auth']->forgetGuards();

    $this->getJson(STATS_URL)
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});
