<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Play;
use App\Models\User;
use App\Models\WeeklyPick;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Tests\Support\ApiRequest;
use Tests\Support\RequestResult;
use Tests\Support\SimultaneousRequests;

/** Saves a collector with records, and returns their token. */
function collectorWithRecords(int $count): string
{
    $user = User::factory()->create();
    test()->collection = Collection::factory()->for($user)->create();
    test()->itemIds = CollectionItem::factory()->count($count)->for(test()->collection)->create()->modelKeys();

    return $user->createToken('iPhone')->plainTextToken;
}

function highlightsRequest(string $token): ApiRequest
{
    return ApiRequest::json('GET', 'collection/highlights?time_zone=UTC', token: $token);
}

function playRequest(string $token): ApiRequest
{
    return ApiRequest::json('POST', 'collection/items/'.test()->itemIds[0].'/plays', [
        'idempotency_key' => '6f9619ff-8b86-4d01-b42d-00c04fc964ff',
    ], $token);
}

/** @return array<string, int> */
function picksIn(RequestResult $result): array
{
    return array_column(array_map(
        fn (array $pick): array => [$pick['week_of'], $pick['item']['id']],
        $result->body['data']['weekly_picks'],
    ), 1, 0);
}

it('gives two devices the same weekly picks', function (): void {
    SimultaneousRequests::inEveryOrder(
        fn (): array => [highlightsRequest($token = collectorWithRecords(6)), highlightsRequest($token)],
        function (RequestResult $one, RequestResult $other): void {
            expectAnswer($one, [200]);
            expectAnswer($other, [200]);
            expect(picksIn($one))->not->toBe([])->toBe(picksIn($other))
                ->and(WeeklyPick::count())->toBe(count(picksIn($one)));
        },
    );
});

it('never keeps the pick of a record that is being removed', function (): void {
    SimultaneousRequests::inEveryOrder(
        // As many records as weeks, so the one that goes is always picked.
        fn (): array => [
            highlightsRequest($token = collectorWithRecords(1)),
            ApiRequest::json('DELETE', 'collection/items/'.test()->itemIds[0], token: $token),
        ],
        function (RequestResult $highlights, RequestResult $removal): void {
            expectAnswer($highlights, [200]);
            expectAnswer($removal, [204]);
            expect(CollectionItem::count())->toBe(0)->and(WeeklyPick::count())->toBe(0);
        },
    );
});

it('chooses the weekly pick while the collection changes', function (): void {
    SimultaneousRequests::inEveryOrder(
        function (): array {
            $token = collectorWithRecords(3);
            $wished = WishlistItem::factory()->for(Wishlist::factory()->for(test()->collection->user))->create();

            return [highlightsRequest($token), ApiRequest::json('POST', 'collection/items', [
                'discogs_id' => $wished->release->discogs_id, 'wishlist_item_id' => $wished->id,
            ], $token)];
        },
        function (RequestResult $highlights, RequestResult $gotIt): void {
            expectAnswer($highlights, [200]);
            expectAnswer($gotIt, [201]);
            expect(CollectionItem::count())->toBe(4);
        },
    );
});

it('saves a play once when the same request arrives twice', function (): void {
    SimultaneousRequests::inEveryOrder(
        fn (): array => [playRequest($token = collectorWithRecords(1)), playRequest($token)],
        function (RequestResult $one, RequestResult $other): void {
            expectAnswer($one, [200, 201]);
            expectAnswer($other, [200, 201]);
            expect([$one->status, $other->status])->toContain(200, 201)
                ->and($one->body['data']['id'])->toBe($other->body['data']['id'])
                ->and(Play::count())->toBe(1);
        },
    );
});

it('leaves no play of a record that is being removed', function (): void {
    SimultaneousRequests::inEveryOrder(
        fn (): array => [
            playRequest($token = collectorWithRecords(1)),
            ApiRequest::json('DELETE', 'collection/items/'.test()->itemIds[0], token: $token),
        ],
        function (RequestResult $play, RequestResult $removal): void {
            expectAnswer($play, [201, 404]);
            expectAnswer($removal, [204]);
            expect(CollectionItem::count())->toBe(0)->and(Play::count())->toBe(0);
        },
    );
});

it('saves a play while the weekly pick is chosen', function (): void {
    SimultaneousRequests::inEveryOrder(
        fn (): array => [playRequest($token = collectorWithRecords(2)), highlightsRequest($token)],
        function (RequestResult $play, RequestResult $highlights): void {
            expectAnswer($play, [201]);
            expectAnswer($highlights, [200]);
        },
    );
});
