<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

const HIGHLIGHTS_URL = '/api/v1/collection/highlights';

beforeEach(function (): void {
    // A Thursday.
    $this->travelTo('2026-12-31 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** @param array<string, mixed> $release */
function shelve(User $user, ?string $addedAt = null, array $release = []): CollectionItem
{
    return CollectionItem::factory()->create([
        'collection_id' => Collection::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])->id,
        'release_id' => Release::factory()->create($release)->id,
        'created_at' => $addedAt ?? now(),
    ]);
}

/** @return array<string, mixed> */
function highlights(?string $timeZone = null): array
{
    $query = $timeZone === null ? '' : '?'.http_build_query(['time_zone' => $timeZone]);

    return test()->getJson(HIGHLIGHTS_URL.$query)->assertOk()->json('data');
}

it('returns the totals of the collection and the wishlist', function (): void {
    shelve($this->user);
    shelve($this->user);
    shelve(User::factory()->create());
    WishlistItem::factory()->create([
        'wishlist_id' => Wishlist::factory()->create(['user_id' => $this->user->id])->id,
    ]);
    WishlistItem::factory()->create();

    expect(highlights())->toMatchArray(['collection_count' => 2, 'wishlist_count' => 1]);
});

it('returns the four newest records, newest first', function (): void {
    $items = array_map(
        fn (string $addedAt): CollectionItem => shelve($this->user, $addedAt),
        ['2026-12-05 10:00:00', '2026-12-01 10:00:00', '2026-12-03 10:00:00', '2026-12-03 10:00:00', '2026-12-04 10:00:00'],
    );
    shelve(User::factory()->create());

    expect(array_column(highlights()['recently_added'], 'id'))
        ->toBe([$items[0]->id, $items[4]->id, $items[3]->id, $items[2]->id]);
});

it('returns records with the shape of the collection list', function (): void {
    shelve($this->user, release: [
        'master_id' => 7654,
        'label' => 'CBS',
        'catalog_number' => 'CLASH 3',
        'country' => 'UK',
        'format' => 'Vinyl, LP, Album',
        'genres' => ['Rock'],
        'styles' => ['Punk'],
    ]);

    $listed = $this->getJson('/api/v1/collection')->assertOk()->json('data.0');

    expect(highlights()['recently_added'])->toBe([$listed]);
});

it('requires a session', function (): void {
    $this->app['auth']->forgetGuards();

    $this->getJson(HIGHLIGHTS_URL)
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('refuses an unknown time zone', function (string $query): void {
    $this->getJson(HIGHLIGHTS_URL.'?'.$query)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors(['time_zone'], 'error.fields');
})->with(['time_zone=Mars/Olympus', 'time_zone[]=UTC', 'time_zone=']);

it('accepts the older time zone names that phones send', function (): void {
    $this->getJson(HIGHLIGHTS_URL.'?time_zone=Asia/Calcutta')->assertOk();
});
