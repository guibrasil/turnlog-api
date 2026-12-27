<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->fake = new FakeDiscogsClient;
    $this->app->instance(DiscogsClient::class, $this->fake);
    $this->user = User::factory()->create();
});

function pressings(int ...$ids): array
{
    return ['results' => array_map(
        fn (int $id): array => ['id' => $id, 'title' => 'Radiohead - OK Computer', 'master_id' => 21491],
        $ids,
    )];
}

it('returns every pressing with the barcode', function (): void {
    $this->fake->fakeBarcode('5099748521828', ['results' => [
        [
            'id' => 4947580,
            'master_id' => 21491,
            'title' => 'Radiohead - OK Computer',
            'year' => '1997',
            'cover_image' => 'https://example.com/cover.jpg',
            'label' => ['Parlophone'],
            'catno' => 'NODATA 02',
            'country' => 'UK',
            'formats' => [['name' => 'Vinyl', 'descriptions' => ['LP', 'Album']]],
            'genre' => ['Rock'],
            'style' => ['Alternative Rock'],
        ],
        ['id' => 9287809, 'master_id' => 21491, 'title' => 'Radiohead - OK Computer', 'country' => 'Europe'],
    ]]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/v1/releases/barcode/5099748521828')
        ->assertOk()
        ->assertJsonPath('data.*.id', [4947580, 9287809])
        ->assertJsonPath('data.*.country', ['UK', 'Europe'])
        ->assertJsonPath('data.0', [
            'id' => 4947580,
            'master_id' => 21491,
            'title' => 'OK Computer',
            'artist' => 'Radiohead',
            'year' => 1997,
            'cover_url' => 'https://example.com/cover.jpg',
            'label' => 'Parlophone',
            'catalog_number' => 'NODATA 02',
            'country' => 'UK',
            'format' => 'Vinyl, LP, Album',
            'genres' => ['Rock'],
            'styles' => ['Alternative Rock'],
            'library' => [
                'collection_item_id' => null,
                'wishlist_item_id' => null,
                'owns_other_pressing' => false,
            ],
        ]);

    expect($response->json())->toHaveKeys(['data'])->toHaveCount(1);
});

it('saves nothing and makes no request for each pressing', function (): void {
    $this->fake->fakeBarcode('5099748521828', pressings(1, 2, 3));

    $this->actingAs($this->user)
        ->getJson('/api/v1/releases/barcode/5099748521828')
        ->assertJsonCount(3, 'data');

    expect($this->fake->getReleaseCalls())->toBe(0);
    $this->assertDatabaseEmpty('releases');
});

it('returns an empty list when nothing matches', function (): void {
    $this->actingAs($this->user)
        ->getJson('/api/v1/releases/barcode/0000000000000')
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('finds UPC and EAN forms of the same number, without repeats', function (string $scanned): void {
    $this->fake->fakeBarcode('074643544726', pressings(1, 2));
    $this->fake->fakeBarcode('0074643544726', pressings(2, 3));

    $this->actingAs($this->user)
        ->getJson('/api/v1/releases/barcode/'.rawurlencode($scanned))
        ->assertOk()
        ->assertJsonPath('data.*.id', [1, 2, 3]);
})->with(['074643544726', '0074643544726', '0 74643 54472 6', '0-74643-54472-6']);

it('returns 404 for something that is not a barcode', function (string $barcode): void {
    $this->actingAs($this->user)
        ->getJson('/api/v1/releases/barcode/'.rawurlencode($barcode))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with(['NOTABARCODE', '50997A8521828', ' ', '-', 'far too long' => str_repeat('1', 300)]);

it('requires authentication', function (): void {
    $this->getJson('/api/v1/releases/barcode/5099748521828')
        ->assertUnauthorized();
});

describe('asking Discogs', function (): void {
    beforeEach(function (): void {
        config(['services.discogs.token' => 'test-token']);
        $this->app->forgetInstance(DiscogsClient::class);
        $this->actingAs($this->user);
    });

    it('asks only for vinyl', function (): void {
        Http::fake(['*' => Http::response(pressings(1))]);

        $this->getJson('/api/v1/releases/barcode/5099748521828')->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['barcode'] === '5099748521828'
            && $request['type'] === 'release'
            && $request['format'] === 'Vinyl');
    });

    it('does not return half a list when one form fails', function (): void {
        Http::fake(['*' => Http::sequence()->push(pressings(1))->push(null, 429, ['Retry-After' => '30'])]);

        $this->getJson('/api/v1/releases/barcode/074643544726')
            ->assertStatus(502)
            ->assertHeader('Retry-After', '30')
            ->assertJsonPath('error.code', 'discogs_unavailable');
    });
});
