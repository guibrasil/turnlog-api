<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Models\Release;
use App\Models\User;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->app->instance(DiscogsClient::class, new FakeDiscogsClient);
    $this->release = Release::factory()->create();
});

dataset('lists', ['collection', 'wishlist']);

it('returns 201 for a new album and 200 with the same item after that', function (string $list): void {
    $body = ['discogs_id' => $this->release->discogs_id];

    $first = $this->postJson("/api/v1/{$list}/items", $body)->assertCreated();
    $this->travel(1)->day();
    $second = $this->postJson("/api/v1/{$list}/items", $body)->assertOk();

    expect($second->json())->toBe($first->json())
        ->and($first->json('data'))->toHaveKeys(['id', 'added_at', 'section', 'release']);
    $this->assertDatabaseCount("{$list}_items", 1);
})->with('lists');

it('lets two collectors save the same album', function (string $list): void {
    $body = ['discogs_id' => $this->release->discogs_id];
    $this->postJson("/api/v1/{$list}/items", $body)->assertCreated();

    $this->actingAs(User::factory()->create())->postJson("/api/v1/{$list}/items", $body)->assertCreated();

    $this->assertDatabaseCount("{$list}_items", 2);
})->with('lists');
