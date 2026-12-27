<?php

declare(strict_types=1);

use App\Discogs\CachingDiscogsClient;
use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

const NOT_IN_LIBRARY = [
    'collection_item_id' => null,
    'wishlist_item_id' => null,
    'owns_other_pressing' => false,
];

beforeEach(function (): void {
    $this->fake = new FakeDiscogsClient;
    $this->app->instance(DiscogsClient::class, $this->fake);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    // The same album through each endpoint: release 100, a pressing of master 7.
    $album = ['id' => 100, 'title' => 'The Clash - London Calling', 'master_id' => 7];
    $this->fake->fakeSearch(['results' => [$album], 'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1]]);
    $this->fake->fakeBarcode('5099748521828', ['results' => [$album]]);
    $this->fake->fakeRelease(100, ['id' => 100, 'title' => 'London Calling', 'master_id' => 7]);
});

function collect_release(User $user, int $discogsId, ?int $masterId = null): CollectionItem
{
    $release = Release::firstWhere('discogs_id', $discogsId)
        ?? Release::factory()->create(['discogs_id' => $discogsId, 'master_id' => $masterId]);

    return Collection::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])
        ->items()->create(['release_id' => $release->id]);
}

function wish_for_release(User $user, int $discogsId, ?int $masterId = null): WishlistItem
{
    $release = Release::firstWhere('discogs_id', $discogsId)
        ?? Release::factory()->create(['discogs_id' => $discogsId, 'master_id' => $masterId]);

    return Wishlist::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])
        ->items()->create(['release_id' => $release->id]);
}

dataset('endpoints', [
    'search' => ['/api/v1/releases/search?q=clash', 'data.0.library'],
    'barcode' => ['/api/v1/releases/barcode/5099748521828', 'data.0.library'],
    'details' => ['/api/v1/releases/100', 'data.library'],
]);

it('says when an album is in neither list', function (string $url, string $library): void {
    $this->getJson($url)->assertOk()->assertJsonPath($library, NOT_IN_LIBRARY);
})->with('endpoints');

it('includes the id of the collection item', function (string $url, string $library): void {
    $item = collect_release($this->user, 100, 7);

    $this->getJson($url)->assertOk()
        ->assertJsonPath($library, [...NOT_IN_LIBRARY, 'collection_item_id' => $item->id]);
})->with('endpoints');

it('includes the id of the wishlist item', function (string $url, string $library): void {
    collect_release($this->user, 999); // So that the two ids differ.
    collect_release($this->user, 998);
    $item = wish_for_release($this->user, 100, 7);

    $this->getJson($url)->assertOk()
        ->assertJsonPath($library, [...NOT_IN_LIBRARY, 'wishlist_item_id' => $item->id]);
})->with('endpoints');

it('recognizes another pressing of the same album', function (string $url, string $library): void {
    collect_release($this->user, 200, 7);

    $this->getJson($url)->assertOk()
        ->assertJsonPath($library, [...NOT_IN_LIBRARY, 'owns_other_pressing' => true]);
})->with('endpoints');

it('recognizes another pressing when this one is owned too', function (string $url, string $library): void {
    $item = collect_release($this->user, 100, 7);
    collect_release($this->user, 200, 7);

    $this->getJson($url)->assertOk()
        ->assertJsonPath($library, [
            'collection_item_id' => $item->id,
            'wishlist_item_id' => null,
            'owns_other_pressing' => true,
        ]);
})->with('endpoints');

it('does not count another pressing on the wishlist as owned', function (string $url, string $library): void {
    wish_for_release($this->user, 200, 7);

    $this->getJson($url)->assertOk()->assertJsonPath($library, NOT_IN_LIBRARY);
})->with('endpoints');

it('does not mix up a master id and a release id', function (string $url, string $library): void {
    collect_release($this->user, 7, 300);
    wish_for_release($this->user, 7);

    $this->getJson($url)->assertOk()->assertJsonPath($library, NOT_IN_LIBRARY);
})->with('endpoints');

it('does not treat albums without a master as the same album', function (?int $noMaster): void {
    collect_release($this->user, 200);
    $this->fake->fakeSearch(['results' => [['id' => 100, 'title' => 'A - B', 'master_id' => $noMaster]], 'pagination' => []]);

    $this->getJson('/api/v1/releases/search?q=clash')->assertJsonPath('data.0.library', NOT_IN_LIBRARY);
})->with([null, 0]);

it('never shows what another collector has', function (string $url, string $library): void {
    $other = User::factory()->create();
    collect_release($other, 100, 7);
    collect_release($other, 200, 7);
    wish_for_release($other, 100);

    $this->getJson($url)->assertOk()->assertJsonPath($library, NOT_IN_LIBRARY);
})->with('endpoints');

it('shares the Discogs reply between collectors, but not their library', function (string $url, string $library): void {
    $this->app->instance(DiscogsClient::class, new CachingDiscogsClient($this->fake));
    collect_release($this->user, 200, 7);
    $this->getJson($url)->assertJsonPath("{$library}.owns_other_pressing", true);

    // An empty fake: the second collector can only be served from the cache.
    $this->app->instance(DiscogsClient::class, new CachingDiscogsClient(new FakeDiscogsClient));
    $this->actingAs(User::factory()->create());
    $this->getJson($url)->assertOk()->assertJsonPath($library, NOT_IN_LIBRARY);
})->with('endpoints');

it('never stores library values in the cache', function (): void {
    $this->app->instance(DiscogsClient::class, new CachingDiscogsClient($this->fake));
    collect_release($this->user, 200, 7);

    $written = [];
    Event::listen(function (KeyWritten $event) use (&$written): void {
        $written[$event->key] = $event->value;
    });
    $this->getJson('/api/v1/releases/search?q=clash')->assertOk();
    $this->getJson('/api/v1/releases/barcode/5099748521828')->assertOk();
    $this->getJson('/api/v1/releases/100')->assertOk();

    $replies = array_filter($written, fn (string $key): bool => str_starts_with($key, 'discogs:'), ARRAY_FILTER_USE_KEY);
    expect($replies)->toHaveCount(3)
        ->and(json_encode($replies))->not->toContain('library', 'collection_item_id', 'owns_other_pressing');
});

it('looks up a whole page in one query', function (): void {
    $results = array_map(
        fn (int $id): array => ['id' => $id, 'title' => "Artist - Album {$id}", 'master_id' => $id + 5000],
        range(1, 50),
    );
    $this->fake->fakeSearch(['results' => $results, 'pagination' => []]);
    foreach (range(1, 10) as $id) {
        collect_release($this->user, $id, $id + 5000);
        wish_for_release($this->user, $id);
    }

    DB::enableQueryLog();
    $this->getJson('/api/v1/releases/search?q=artist')->assertOk()->assertJsonCount(50, 'data');

    $queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], '_items'));
    expect($queries)->toHaveCount(1);
});
