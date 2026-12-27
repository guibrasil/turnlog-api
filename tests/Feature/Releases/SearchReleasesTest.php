<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Models\User;

beforeEach(function (): void {
    $this->fake = new FakeDiscogsClient;
    $this->app->instance(DiscogsClient::class, $this->fake);
});

it('returns normalized results for an authenticated user', function (): void {
    $this->fake->fakeSearch([
        'results' => [
            [
                'id' => 249504,
                'title' => 'Pink Floyd - The Dark Side Of The Moon',
                'year' => '1973',
                'thumb' => 'https://example.com/thumb.jpg',
                'cover_image' => 'https://example.com/cover.jpg',
                'label' => ['Harvest'],
                'genre' => ['Rock'],
                'style' => ['Psychedelic Rock', 'Prog Rock'],
            ],
        ],
        'pagination' => ['page' => 1, 'pages' => 10, 'per_page' => 50, 'items' => 500],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=pink+floyd')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'title', 'artist', 'year', 'label', 'cover_url', 'genres', 'styles']],
            'meta' => ['page', 'pages', 'per_page', 'total'],
        ])
        ->assertJsonPath('data.0.id', 249504)
        ->assertJsonPath('data.0.title', 'The Dark Side Of The Moon')
        ->assertJsonPath('data.0.artist', 'Pink Floyd')
        ->assertJsonPath('data.0.year', 1973)
        ->assertJsonPath('data.0.label', 'Harvest')
        ->assertJsonPath('data.0.cover_url', 'https://example.com/cover.jpg')
        ->assertJsonPath('data.0.genres', ['Rock'])
        ->assertJsonPath('data.0.styles', ['Psychedelic Rock', 'Prog Rock'])
        ->assertJsonPath('meta.total', 500);
});

it('prefers cover_image over thumb for cover_url', function (): void {
    $this->fake->fakeSearch([
        'results' => [[
            'id' => 1, 'title' => 'Artist - Album',
            'cover_image' => 'https://example.com/cover.jpg',
            'thumb' => 'https://example.com/thumb.jpg',
        ]],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test')
        ->assertJsonPath('data.0.cover_url', 'https://example.com/cover.jpg');
});

it('falls back to thumb when cover_image is absent', function (): void {
    $this->fake->fakeSearch([
        'results' => [[
            'id' => 1, 'title' => 'Artist - Album',
            'thumb' => 'https://example.com/thumb.jpg',
        ]],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test')
        ->assertJsonPath('data.0.cover_url', 'https://example.com/thumb.jpg');
});

it('splits artist and title on the first occurrence of " - "', function (): void {
    $this->fake->fakeSearch([
        'results' => [[
            'id' => 1,
            'title' => 'Miles Davis - Kind of Blue - Legacy Edition',
        ]],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=miles')
        ->assertJsonPath('data.0.artist', 'Miles Davis')
        ->assertJsonPath('data.0.title', 'Kind of Blue - Legacy Edition');
});

it('returns empty artist when the title has no " - " separator', function (): void {
    $this->fake->fakeSearch([
        'results' => [['id' => 1, 'title' => 'Unknown Album']],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test')
        ->assertJsonPath('data.0.artist', '')
        ->assertJsonPath('data.0.title', 'Unknown Album');
});

it('casts year string to integer', function (): void {
    $this->fake->fakeSearch([
        'results' => [['id' => 1, 'title' => 'A - B', 'year' => '1997']],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $response = $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test')
        ->assertOk();

    expect($response->json('data.0.year'))->toBe(1997);
});

it('returns null year when the field is absent', function (): void {
    $this->fake->fakeSearch([
        'results' => [['id' => 1, 'title' => 'A - B']],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test')
        ->assertJsonPath('data.0.year', null);
});

it('returns the same release fields as the collection', function (array $format): void {
    $this->fake->fakeSearch([
        'results' => [[
            'id' => 249504,
            'master_id' => 5460,
            'title' => 'The Clash - London Calling',
            'year' => '1979',
            'thumb' => 'https://example.com/thumb.jpg',
            'cover_image' => 'https://example.com/cover.jpg',
            'label' => ['CBS', 'Other'],
            'catno' => 'CBS CLASH 3',
            'country' => 'UK',
            'genre' => ['Rock'],
            'style' => ['Punk'],
            'resource_url' => 'https://api.discogs.com/releases/249504',
            ...$format,
        ]],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=clash')
        ->assertOk()
        ->assertExactJson([
            'data' => [[
                'id' => 249504,
                'master_id' => 5460,
                'title' => 'London Calling',
                'artist' => 'The Clash',
                'year' => 1979,
                'cover_url' => 'https://example.com/cover.jpg',
                'label' => 'CBS',
                'catalog_number' => 'CBS CLASH 3',
                'country' => 'UK',
                'format' => 'Vinyl, LP, Album',
                'genres' => ['Rock'],
                'styles' => ['Punk'],
                'library' => [
                    'collection_item_id' => null,
                    'wishlist_item_id' => null,
                    'owns_other_pressing' => false,
                ],
            ]],
            'meta' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'total' => 1],
        ]);
})->with([
    'formats in detail' => [[
        'format' => ['Vinyl', 'LP', 'Album', 'CD'],
        'formats' => [['name' => 'Vinyl', 'descriptions' => ['LP', 'Album']], ['name' => 'CD']],
    ]],
    'only a list of formats' => [['format' => ['Vinyl', 'LP', 'Album']]],
]);

it('copes with results that have only an id and a title', function (array $broken): void {
    $this->fake->fakeSearch(['results' => [['id' => 1, 'title' => 'A - B', ...$broken]], 'pagination' => []]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'B')
        ->assertJsonPath('data.0.cover_url', null)
        ->assertJsonPath('data.0.label', null)
        ->assertJsonPath('data.0.format', null)
        ->assertJsonPath('data.0.genres', []);
})->with([
    'nothing else' => [[]],
    'empty values' => [['year' => '', 'cover_image' => '', 'thumb' => '', 'label' => [], 'format' => [], 'formats' => [], 'genre' => []]],
    'wrong types' => [['year' => [], 'cover_image' => [], 'thumb' => 5, 'label' => 'x', 'format' => 'x', 'formats' => 'x', 'genre' => 'x']],
]);

it('includes pagination metadata', function (): void {
    $this->fake->fakeSearch([
        'results' => [],
        'pagination' => ['page' => 3, 'pages' => 20, 'per_page' => 50, 'items' => 1000],
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=radiohead&page=3')
        ->assertOk()
        ->assertJsonPath('meta.page', 3)
        ->assertJsonPath('meta.pages', 20)
        ->assertJsonPath('meta.total', 1000);
});

it('requires the q parameter', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['q'], 'error.fields');
});

it('rejects an invalid page value', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/releases/search?q=test&page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page'], 'error.fields');
});

it('requires authentication', function (): void {
    $this->getJson('/api/v1/releases/search?q=pink+floyd')
        ->assertUnauthorized();
});
