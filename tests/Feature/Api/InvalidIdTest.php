<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Exceptions\Discogs\DiscogsNotFoundException;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->actingAs(User::factory()->create());
    $this->discogs = new FakeDiscogsClient;
    $this->discogs->failWith(new DiscogsNotFoundException('Release not found on Discogs.'));
    $this->app->instance(DiscogsClient::class, $this->discogs);
});

it('returns 404 for an invalid id in the address', function (string $method, string $path, string $id): void {
    $this->json($method, "/api/v1/{$path}/{$id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with([
    'collection item' => ['DELETE', 'collection/items'],
    'wishlist item' => ['DELETE', 'wishlist/items'],
    'release' => ['GET', 'releases'],
])->with(['abc', '-1', '0', '1.5', '12abc', '9223372036854775807', '9223372036854775808', '12345678901234567890123']);

it('returns 404 for an invalid play', function (string $id): void {
    $item = CollectionItem::factory()->for(Collection::factory()->for(auth()->user()))->create();

    $this->deleteJson("/api/v1/collection/items/{$item->id}/plays/{$id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with(['abc', '-1', '0', '1.5', '9223372036854775808', '12345678901234567890123']);

it('returns 404 for an invalid record when a play is saved', function (string $id): void {
    $this->postJson("/api/v1/collection/items/{$id}/plays", ['idempotency_key' => (string) Str::uuid()])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with(['abc', '-1', '0', '1.5', '9223372036854775808', '12345678901234567890123']);

it('returns 422 for an invalid id in the body', function (string $list, string $field, mixed $value): void {
    $this->postJson("/api/v1/{$list}/items", [
        'discogs_id' => Release::factory()->create()->discogs_id,
        $field => $value,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field], 'error.fields');
})->with([
    'collection, album' => ['collection', 'discogs_id'],
    'collection, wishlist item' => ['collection', 'wishlist_item_id'],
    'wishlist, album' => ['wishlist', 'discogs_id'],
    'wishlist, collection item' => ['wishlist', 'collection_item_id'],
])->with([
    'text' => 'abc',
    'zero' => 0,
    'negative' => -1,
    'fraction' => 1.5,
    '23 digits' => '12345678901234567890123',
    'list' => [[[1]]],
]);

it('returns 422 for an invalid page', function (string $list, string $page): void {
    $this->getJson("/api/v1/{$list}?page={$page}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page'], 'error.fields');
})->with(['collection', 'wishlist'])->with(['abc', '0', '9223372036854775807', '12345678901234567890123']);
