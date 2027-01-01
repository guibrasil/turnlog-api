<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Tests\Support\ApiRequest;
use Tests\Support\RequestResult;
use Tests\Support\SimultaneousRequests;

const WISHED_AT = '2026-03-04 05:06:07';

/** Saves a collector with one album, in the lists that are named, and keeps what the requests need. */
function collectorWith(bool $inWishlist = false, bool $inCollection = false): void
{
    $user = User::factory()->create();
    test()->token = $user->createToken('iPhone')->plainTextToken;
    test()->album = Release::factory()->create();
    $collection = Collection::factory()->for($user)->create();
    $wishlist = Wishlist::factory()->for($user)->create();
    test()->wishedId = $inWishlist
        ? WishlistItem::factory()->for($wishlist)->for(test()->album)->create(['created_at' => WISHED_AT])->id
        : 0;
    test()->ownedId = $inCollection
        ? CollectionItem::factory()->for($collection)->for(test()->album)
            ->create(['wishlisted_at' => WISHED_AT, 'created_by_move' => true])->id
        : 0;
}

/** What the apps can ask about the album. */
function libraryRequest(string $action): ApiRequest
{
    $album = ['discogs_id' => test()->album->discogs_id];

    return match ($action) {
        'add' => ApiRequest::json('POST', 'collection/items', $album, test()->token),
        'got it' => ApiRequest::json('POST', 'collection/items', [...$album, 'wishlist_item_id' => test()->wishedId], test()->token),
        'remove' => ApiRequest::json('DELETE', 'collection/items/'.test()->ownedId, token: test()->token),
        'wish' => ApiRequest::json('POST', 'wishlist/items', $album, test()->token),
        'undo' => ApiRequest::json('POST', 'wishlist/items', [...$album, 'collection_item_id' => test()->ownedId], test()->token),
        'stop wishing' => ApiRequest::json('DELETE', 'wishlist/items/'.test()->wishedId, token: test()->token),
    };
}

it('never blocks "Got it" and Undo of the same album', function (): void {
    $deadlocks = SimultaneousRequests::deadlocks();

    SimultaneousRequests::inEveryOrder(
        function (): array {
            collectorWith(inWishlist: true, inCollection: true);

            return [libraryRequest('got it'), libraryRequest('undo')];
        },
        function (RequestResult $gotIt, RequestResult $undo): void {
            expectAnswer($gotIt, [200, 201]);
            expectAnswer($undo, [200, 201]);
            expect(CollectionItem::count() + WishlistItem::count())->toBeGreaterThan(0);
        },
    );

    // Trying again would hide a wrong order, so the database must never have had to stop one.
    expect(SimultaneousRequests::deadlocks())->toBe($deadlocks);
});

it('keeps an album and its wishlist date', function (array $lists, string $one, string $other): void {
    $deadlocks = SimultaneousRequests::deadlocks();

    SimultaneousRequests::inEveryOrder(
        function () use ($lists, $one, $other): array {
            collectorWith(...$lists);

            return [libraryRequest($one), libraryRequest($other)];
        },
        function (RequestResult $first, RequestResult $second) use ($one, $other): void {
            $isRemoved = array_intersect(['remove', 'stop wishing'], [$one, $other]) !== [];

            foreach ([$first, $second] as $result) {
                // What was removed first can't be found any more.
                expectAnswer($result, $isRemoved ? [200, 201, 204, 404] : [200, 201]);
            }

            expect(CollectionItem::count())->toBeLessThanOrEqual(1)
                ->and(WishlistItem::count())->toBeLessThanOrEqual(1);

            if (! $isRemoved) {
                expect(CollectionItem::count() + WishlistItem::count())->toBeGreaterThan(0)
                    ->and([...CollectionItem::pluck('wishlisted_at'), ...WishlistItem::pluck('created_at')])
                    ->each(fn ($date) => $date->toDateTimeString()->toBe(WISHED_AT));
            }
        },
    );

    expect(SimultaneousRequests::deadlocks())->toBe($deadlocks);
})->with([
    'two taps on "Got it"' => [['inWishlist' => true], 'got it', 'got it'],
    '"Got it" and adding' => [['inWishlist' => true], 'got it', 'add'],
    'two taps on Add' => [['inWishlist' => true], 'add', 'add'],
    'two taps on Undo' => [['inCollection' => true], 'undo', 'undo'],
    'Undo and adding' => [['inCollection' => true], 'undo', 'add'],
    'Undo and adding, in both lists' => [['inWishlist' => true, 'inCollection' => true], 'undo', 'add'],
    'Undo and removing' => [['inCollection' => true], 'undo', 'remove'],
    'adding and removing' => [['inWishlist' => true, 'inCollection' => true], 'add', 'remove'],
    '"Got it" and removing' => [['inWishlist' => true, 'inCollection' => true], 'got it', 'remove'],
    'two taps on Remove' => [['inCollection' => true], 'remove', 'remove'],
    '"Got it" and removing from the wishlist' => [['inWishlist' => true], 'got it', 'stop wishing'],
    'Undo and removing from the wishlist' => [['inWishlist' => true, 'inCollection' => true], 'undo', 'stop wishing'],
]);

it('saves a new album once for a new collector', function (string $one, string $other, int $owned, int $wished): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($one, $other): array {
            $token = User::factory()->create()->createToken('iPhone')->plainTextToken;

            return array_map(
                fn (string $list): ApiRequest => ApiRequest::json('POST', "{$list}/items", ['discogs_id' => 7], $token)
                    ->whenDiscogsHas(['id' => 7, 'title' => 'Debut', 'artists' => [['name' => 'Björk']]]),
                [$one, $other],
            );
        },
        function (RequestResult $first, RequestResult $second) use ($owned, $wished): void {
            expectAnswer($first, [200, 201]);
            expectAnswer($second, [200, 201]);
            expect(Release::count())->toBe(1)
                ->and(CollectionItem::count())->toBe($owned)
                ->and(WishlistItem::count())->toBeLessThanOrEqual($wished)
                ->and(Collection::count())->toBeLessThanOrEqual(1)
                ->and(Wishlist::count())->toBe(1);
        },
    );
})->with([
    'to the collection' => ['collection', 'collection', 1, 0],
    'to the wishlist' => ['wishlist', 'wishlist', 0, 1],
    'one to each list' => ['collection', 'wishlist', 1, 1],
]);

it('answers everyone when many requests arrive at once', function (): void {
    foreach (range(1, 20) as $round) {
        SimultaneousRequests::emptyTables();
        collectorWith(inWishlist: true, inCollection: true);

        $results = SimultaneousRequests::together(array_map(
            fn (string $action): ApiRequest => libraryRequest($action)->countedInDatabase(),
            ['got it', 'undo', 'add', 'got it', 'undo', 'wish', 'remove', 'undo'],
        ));

        foreach ($results as $result) {
            expectAnswer($result, [200, 201, 204, 404]);
        }
        expect(CollectionItem::count())->toBeLessThanOrEqual(1)
            ->and(WishlistItem::count())->toBeLessThanOrEqual(1);
    }
});
