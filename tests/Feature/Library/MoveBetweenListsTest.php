<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Play;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->app->instance(DiscogsClient::class, new FakeDiscogsClient);
    $this->release = Release::factory()->create();
    $this->wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
    $this->collection = Collection::factory()->create(['user_id' => $this->user->id]);
    $this->travelTo('2026-12-27 10:00:00');
});

function wishedOn(string $date): WishlistItem
{
    return WishlistItem::factory()->create([
        'wishlist_id' => test()->wishlist->id,
        'release_id' => test()->release->id,
        'created_at' => $date,
    ]);
}

function owned(): CollectionItem
{
    return CollectionItem::factory()->create([
        'collection_id' => test()->collection->id,
        'release_id' => test()->release->id,
        'created_at' => '2026-01-01 10:00:00',
    ]);
}

function gotIt(int $wishlistItemId, ?int $discogsId = null): TestResponse
{
    return test()->postJson('/api/v1/collection/items', [
        'discogs_id' => $discogsId ?? test()->release->discogs_id,
        'wishlist_item_id' => $wishlistItemId,
    ]);
}

function addToCollection(?int $discogsId = null): TestResponse
{
    return test()->postJson('/api/v1/collection/items', [
        'discogs_id' => $discogsId ?? test()->release->discogs_id,
    ]);
}

function undo(int $collectionItemId, ?int $discogsId = null): TestResponse
{
    return test()->postJson('/api/v1/wishlist/items', array_filter([
        'collection_item_id' => $collectionItemId,
        'discogs_id' => $discogsId,
    ]));
}

it('moves an album to the collection and back with its original date', function (): void {
    $wishlistItem = wishedOn('2026-03-04 05:06:07');

    // Twice, because the date must survive every round.
    foreach (range(1, 2) as $round) {
        $itemId = gotIt($wishlistItem->id)
            ->assertCreated()
            ->assertJsonPath('data.added_at', '2026-12-27T10:00:00Z')
            ->assertJsonPath('data.release.id', $this->release->discogs_id)
            ->json('data.id');
        $this->assertDatabaseCount('wishlist_items', 0);

        $wishlistItem->id = undo($itemId)
            ->assertCreated()
            ->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z')
            ->assertJsonPath('data.release.id', $this->release->discogs_id)
            ->json('data.id');
        $this->assertDatabaseCount('collection_items', 0);
    }
});

it('returns the album to its place in the wishlist', function (): void {
    $older = WishlistItem::factory()->create(['wishlist_id' => $this->wishlist->id, 'created_at' => '2026-01-01']);
    $moved = wishedOn('2026-02-01');
    $newer = WishlistItem::factory()->create(['wishlist_id' => $this->wishlist->id, 'created_at' => '2026-03-01']);

    $restoredId = undo(gotIt($moved->id)->json('data.id'))->json('data.id');

    expect($this->getJson('/api/v1/wishlist')->json('data.*.id'))->toBe([$newer->id, $restoredId, $older->id]);
});

it('keeps the existing collection item when the album is already there', function (): void {
    $item = owned();

    gotIt(wishedOn('2026-03-04 05:06:07')->id)
        ->assertOk()
        ->assertJsonPath('data.id', $item->id)
        ->assertJsonPath('data.added_at', '2026-01-01T10:00:00Z');
    $this->assertDatabaseCount('wishlist_items', 0);

    undo($item->id)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');
});

it('keeps a collection item that was there before the move', function (): void {
    $item = owned();
    $wishlistItemId = wishedOn('2026-03-04 05:06:07')->id;

    // Twice, because both dates must survive every round.
    foreach (range(1, 2) as $round) {
        gotIt($wishlistItemId)->assertOk()->assertJsonPath('data.id', $item->id);
        $this->assertDatabaseCount('wishlist_items', 0);

        $wishlistItemId = undo($item->id)
            ->assertCreated()
            ->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z')
            ->json('data.id');

        expect($this->getJson('/api/v1/collection')->json('data'))
            ->toHaveCount(1)
            ->{0}->id->toBe($item->id)
            ->{0}->added_at->toBe('2026-01-01T10:00:00Z');
    }
});

it('keeps a collection item that an earlier move created', function (): void {
    $itemId = gotIt(wishedOn('2026-03-04 05:06:07')->id)->assertCreated()->json('data.id');

    gotIt(wishedOn('2026-05-06 07:08:09')->id)->assertOk()->assertJsonPath('data.id', $itemId);
    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-05-06T07:08:09Z');

    $this->assertDatabaseHas('collection_items', ['id' => $itemId]);
});

it('keeps a collection item that another device added before the move', function (): void {
    $wishlistItemId = wishedOn('2026-03-04 05:06:07')->id;
    $itemId = addToCollection()->assertCreated()->json('data.id');

    gotIt($wishlistItemId)->assertOk()->assertJsonPath('data.id', $itemId);
    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');

    $this->assertDatabaseHas('collection_items', ['id' => $itemId]);
});

it('keeps a moved collection item once the album is added again from the wishlist', function (): void {
    $itemId = gotIt(wishedOn('2026-03-04 05:06:07')->id)->assertCreated()->json('data.id');
    $wishlistItemId = wishedOn('2026-05-06 07:08:09')->id;
    addToCollection()->assertOk()->assertJsonPath('data.id', $itemId);

    gotIt($wishlistItemId)->assertOk();
    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-05-06T07:08:09Z');

    $this->assertDatabaseHas('collection_items', ['id' => $itemId]);
});

it('returns the same wishlist item when an undo that kept the collection item is repeated', function (): void {
    $item = owned();
    gotIt(wishedOn('2026-03-04 05:06:07')->id);
    $restoredId = undo($item->id)->assertCreated()->json('data.id');

    undo($item->id)->assertOk()->assertJsonPath('data.id', $restoredId);
    undo($item->id, $this->release->discogs_id)
        ->assertOk()
        ->assertJsonPath('data.id', $restoredId)
        ->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');

    $this->assertModelExists($item);
    $this->assertDatabaseCount('wishlist_items', 1);
});

it('still removes the collection item when the move that created it was repeated', function (): void {
    $wishlistItemId = wishedOn('2026-03-04 05:06:07')->id;
    $itemId = gotIt($wishlistItemId)->json('data.id');
    gotIt($wishlistItemId)->assertOk();
    addToCollection()->assertOk();

    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');

    $this->assertDatabaseCount('collection_items', 0);
});

it('never undoes a move on an album that was removed and added again', function (): void {
    $oldId = gotIt(wishedOn('2026-03-04 05:06:07')->id)->json('data.id');
    $this->deleteJson("/api/v1/collection/items/{$oldId}")->assertNoContent();
    $newId = addToCollection()->assertCreated()->json('data.id');

    undo($oldId, $this->release->discogs_id)->assertNotFound();
    $this->assertDatabaseCount('wishlist_items', 0);

    undo($newId)->assertCreated();
    $this->assertDatabaseHas('collection_items', ['id' => $newId]);
});

it('keeps a collection item saved before moves were recorded', function (): void {
    $migration = require database_path('migrations/2026_12_29_120000_add_created_by_move_to_collection_items.php');
    $migration->down();
    $savedBefore = [
        'collection_id' => $this->collection->id,
        'release_id' => $this->release->id,
        'created_at' => '2026-01-01 10:00:00',
        'wishlisted_at' => '2026-03-04 05:06:07',
    ];
    $itemId = DB::table('collection_items')->insertGetId($savedBefore);
    $migration->up();

    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');

    $this->assertDatabaseHas('collection_items', ['id' => $itemId, ...$savedBefore]);
});

it('adds an album that was never on the wishlist with the current date', function (): void {
    $item = owned();

    undo($item->id)->assertCreated()->assertJsonPath('data.added_at', '2026-12-27T10:00:00Z');

    $this->assertModelExists($item);
});

it('keeps the existing wishlist item when an undo finds one', function (): void {
    $wishlistItem = wishedOn('2026-03-04 05:06:07');

    $item = owned();

    undo($item->id)->assertOk()->assertJsonPath('data.id', $wishlistItem->id);

    $this->assertModelExists($item);
});

it('returns the same item when a move is repeated', function (): void {
    $wishlistItemId = wishedOn('2026-03-04 05:06:07')->id;
    $itemId = gotIt($wishlistItemId)->json('data.id');

    gotIt($wishlistItemId)->assertOk()->assertJsonPath('data.id', $itemId);

    $restoredId = undo($itemId, $this->release->discogs_id)->json('data.id');
    undo($itemId, $this->release->discogs_id)->assertOk()->assertJsonPath('data.id', $restoredId);
});

it('returns 404 when the item to move is gone or never existed', function (): void {
    gotIt(999)->assertNotFound();
    undo(999)->assertNotFound();
    undo(999, $this->release->discogs_id)->assertNotFound();
    undo(999, 123)->assertNotFound();

    $this->assertDatabaseCount('collection_items', 0);
    $this->assertDatabaseCount('wishlist_items', 0);
});

it('rejects an item that is a different album', function (?int $discogsId): void {
    $discogsId ??= Release::factory()->create()->discogs_id;
    $wishlistItem = wishedOn('2026-03-04 05:06:07');
    gotIt($wishlistItem->id, $discogsId)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['wishlist_item_id'], 'error.fields');

    $wishlistItem->delete();
    undo(owned()->id, $discogsId)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['collection_item_id'], 'error.fields');

    $this->assertDatabaseCount('collection_items', 1);
    $this->assertDatabaseCount('wishlist_items', 0);
})->with(['another saved album' => null, 'an album we never saved' => 123]);

it('never moves an item of another collector', function (): void {
    $theirWish = WishlistItem::factory()->create(['release_id' => $this->release->id]);
    $theirItem = CollectionItem::factory()->create(['release_id' => $this->release->id]);

    gotIt($theirWish->id)->assertNotFound();
    undo($theirItem->id)->assertNotFound();
    undo($theirItem->id, $this->release->discogs_id)->assertNotFound();

    $this->assertModelExists($theirWish);
    $this->assertModelExists($theirItem);
    $this->assertDatabaseCount('collection_items', 1);
    $this->assertDatabaseCount('wishlist_items', 1);
});

it('changes neither list when a move fails halfway', function (): void {
    WishlistItem::deleting(fn () => throw new RuntimeException('Failure'));
    CollectionItem::deleting(fn () => throw new RuntimeException('Failure'));

    $wishlistItem = wishedOn('2026-03-04 05:06:07');
    gotIt($wishlistItem->id)->assertServerError();
    $this->assertModelExists($wishlistItem);
    $this->assertDatabaseCount('collection_items', 0);

    $wishlistItem->newQuery()->delete();
    $item = owned();
    $item->update(['created_by_move' => true]);
    undo($item->id)->assertServerError();
    $this->assertModelExists($item);
    $this->assertDatabaseCount('wishlist_items', 0);
});

it('needs an album or an item to add to the wishlist', function (): void {
    $this->postJson('/api/v1/wishlist/items')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['discogs_id'], 'error.fields');
});

it('takes an album off the wishlist when it is added to the collection', function (): void {
    $other = WishlistItem::factory()->create(['wishlist_id' => $this->wishlist->id]);
    $wishlistItem = wishedOn('2026-03-04 05:06:07');

    $itemId = addToCollection()
        ->assertCreated()
        ->assertJsonPath('data.added_at', '2026-12-27T10:00:00Z')
        ->json('data.id');
    $this->assertModelMissing($wishlistItem);
    $this->assertModelExists($other);

    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');
});

it('takes an album off the wishlist when it is already in the collection', function (): void {
    $item = owned();
    wishedOn('2026-03-04 05:06:07');

    addToCollection()
        ->assertOk()
        ->assertJsonPath('data.id', $item->id)
        ->assertJsonPath('data.added_at', '2026-01-01T10:00:00Z');
    $this->assertDatabaseCount('wishlist_items', 0);
    $this->assertDatabaseCount('collection_items', 1);

    undo($item->id)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');
});

it('adds an album that is not on the wishlist without a wishlist date', function (): void {
    $itemId = addToCollection()->assertCreated()->json('data.id');

    $this->assertDatabaseHas('collection_items', ['id' => $itemId, 'wishlisted_at' => null]);
});

it('keeps the wishlist date when the album is added again', function (): void {
    wishedOn('2026-03-04 05:06:07');
    $itemId = addToCollection()->json('data.id');

    addToCollection()->assertOk()->assertJsonPath('data.id', $itemId);

    undo($itemId)->assertCreated()->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');
});

it('leaves the wishlist of another collector alone when an album is added', function (): void {
    $theirWish = WishlistItem::factory()->create(['release_id' => $this->release->id]);

    $itemId = addToCollection()->assertCreated()->json('data.id');

    $this->assertModelExists($theirWish);
    $this->assertDatabaseHas('collection_items', ['id' => $itemId, 'wishlisted_at' => null]);
});

it('changes neither list when adding a wishlist album fails halfway', function (): void {
    WishlistItem::deleting(fn () => throw new RuntimeException('Failure'));
    $wishlistItem = wishedOn('2026-03-04 05:06:07');

    addToCollection()->assertServerError();
    $this->assertModelExists($wishlistItem);
    $this->assertDatabaseCount('collection_items', 0);

    $item = owned();
    addToCollection()->assertServerError();
    $this->assertModelExists($wishlistItem);
    expect($item->refresh()->wishlisted_at)->toBeNull();
});

it('asks Discogs for a new album before the transaction starts', function (): void {
    $levelOutside = DB::transactionLevel();
    $levelDuringCall = null;
    $this->mock(DiscogsClient::class)
        ->shouldReceive('getRelease')
        ->once()
        ->andReturnUsing(function () use (&$levelDuringCall): array {
            $levelDuringCall = DB::transactionLevel();

            return ['id' => 249504, 'title' => 'London Calling', 'artists' => [['name' => 'The Clash']]];
        });

    addToCollection(249504)->assertCreated();

    expect($levelDuringCall)->toBe($levelOutside);
});

it('keeps the plays of a record that was there before the move', function (): void {
    $play = Play::factory()->for(owned())->create();
    gotIt(wishedOn('2026-11-02 08:30:00')->id)->assertOk();

    undo($play->collection_item_id)->assertCreated();

    expect(Play::sole()->id)->toBe($play->id);
});

it('deletes the plays with a record that the undo deletes', function (): void {
    $itemId = gotIt(wishedOn('2026-11-02 08:30:00')->id)->assertCreated()->json('data.id');
    Play::factory()->for(CollectionItem::find($itemId))->create();

    undo($itemId)->assertCreated();

    expect(Play::count())->toBe(0);
});
