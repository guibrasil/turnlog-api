<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['services.discogs.token' => 'test-token']);
    $this->actingAs(User::factory()->create());
});

function searchReply(array $changes = []): array
{
    return [
        'results' => [['id' => 249504, 'title' => 'The Clash - London Calling']],
        'pagination' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'items' => 1],
        ...$changes,
    ];
}

dataset('unreadable replies', [
    'nothing' => [''],
    'a web page' => ['<html>Maintenance</html>'],
    'JSON cut short' => ['{"id": 249504, "title": "Lond'],
    'null' => ['null'],
    'text' => ['"hello"'],
    'an empty object' => ['{}'],
]);

dataset('incomplete results', [
    'no results' => [['results' => null]],
    'results that are not a list' => [['results' => 'none']],
    'a result that is not an album' => [['results' => ['x']]],
    'a result without an id' => [['results' => [['title' => 'A - B']]]],
    'a result with an id of 0' => [['results' => [['id' => 0, 'title' => 'A - B']]]],
    'a result without a title' => [['results' => [['id' => 1]]]],
    'one incomplete result among others' => [['results' => [['id' => 1, 'title' => 'A - B'], ['id' => 2, 'title' => ' ']]]],
]);

it('returns discogs_unavailable when a reply is unreadable', function (string $path, string $body): void {
    Http::fake(['*' => Http::response($body)]);

    $this->getJson("/api/v1/releases/{$path}")
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'discogs_unavailable');
})->with([
    'search' => 'search?q=clash',
    'barcode' => 'barcode/5099748521828',
    'details' => '249504',
])->with('unreadable replies');

it('returns discogs_unavailable when a search reply is incomplete', function (array $changes): void {
    Http::fake(['*' => Http::response(searchReply($changes))]);

    $this->getJson('/api/v1/releases/search?q=clash')
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'discogs_unavailable');
})->with('incomplete results');

it('returns discogs_unavailable when a search has no page numbers', function (mixed $pagination): void {
    Http::fake(['*' => Http::response(searchReply(['pagination' => $pagination]))]);

    $this->getJson('/api/v1/releases/search?q=clash')
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'discogs_unavailable');
})->with([
    // Without page numbers the app would think it had reached the last page.
    'no pagination' => [null],
    'no page count' => [['page' => 1, 'per_page' => 50, 'items' => 1]],
]);

it('returns discogs_unavailable when a barcode reply is incomplete', function (array $changes): void {
    Http::fake(['*' => Http::response(searchReply($changes))]);

    $this->getJson('/api/v1/releases/barcode/5099748521828')
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'discogs_unavailable');
})->with('incomplete results');

it('returns discogs_unavailable when album details are incomplete', function (array $release): void {
    Http::fake(['*' => Http::response($release)]);

    $this->getJson('/api/v1/releases/249504')
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'discogs_unavailable');

    $this->assertDatabaseEmpty('releases');
})->with([
    'no id' => [['title' => 'London Calling']],
    'no title' => [['id' => 249504]],
    'an empty title' => [['id' => 249504, 'title' => '']],
    'a title that is not text' => [['id' => 249504, 'title' => ['London Calling']]],
]);

it('still accepts an empty search', function (): void {
    Http::fake(['*' => Http::response(searchReply([
        'results' => [],
        'pagination' => ['page' => 1, 'pages' => 0, 'per_page' => 50, 'items' => 0],
    ]))]);

    $this->getJson('/api/v1/releases/search?q=zzzz')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
});

it('does not remember an incomplete reply', function (string $path, array $complete): void {
    Http::fake(['*' => Http::sequence()->push('')->push($complete)]);

    $this->getJson("/api/v1/releases/{$path}")->assertStatus(502);
    $this->getJson("/api/v1/releases/{$path}")->assertOk();
})->with([
    'search' => ['search?q=clash', fn (): array => searchReply()],
    'details' => ['249504', ['id' => 249504, 'title' => 'London Calling']],
]);
