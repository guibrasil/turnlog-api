<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Exceptions\Discogs\DiscogsNotFoundException;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->fake = new FakeDiscogsClient;
    $this->app->instance(DiscogsClient::class, $this->fake);
});

// ── index ────────────────────────────────────────────────────────────────────

describe('GET /wishlist', function (): void {
    it('returns paginated items with release data embedded', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        WishlistItem::factory()->count(3)->create(['wishlist_id' => $wishlist->id]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'added_at', 'release' => ['id', 'title', 'artist', 'year', 'cover_url']]],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 3);
    });

    it('auto-creates a wishlist and returns empty data for a new user', function (): void {
        $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);

        $this->assertDatabaseHas('wishlists', ['user_id' => $this->user->id]);
    });

    it('requires authentication', function (): void {
        $this->getJson('/api/v1/wishlist')->assertUnauthorized();
    });
});

// ── index — sort & search ────────────────────────────────────────────────────

describe('GET /wishlist — sort & search', function (): void {
    it('defaults to newest-first (added_at desc) with no params', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $first = WishlistItem::factory()->create([
            'wishlist_id' => $wishlist->id,
            'created_at' => now()->subMinute(),
        ]);
        $second = WishlistItem::factory()->create(['wishlist_id' => $wishlist->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist')
            ->assertOk();

        expect($response->json('data.0.id'))->toBe($second->id)
            ->and($response->json('data.1.id'))->toBe($first->id);
    });

    it('sorts by artist alphabetically', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $releaseC = Release::factory()->create(['artist' => 'Caribou']);
        $releaseA = Release::factory()->create(['artist' => 'Arca']);
        $releaseB = Release::factory()->create(['artist' => 'Bicep']);
        $wishlist->items()->createMany([
            ['release_id' => $releaseC->id],
            ['release_id' => $releaseA->id],
            ['release_id' => $releaseB->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?sort=artist')
            ->assertOk();

        expect($response->json('data.0.release.artist'))->toBe('Arca')
            ->and($response->json('data.1.release.artist'))->toBe('Bicep')
            ->and($response->json('data.2.release.artist'))->toBe('Caribou');
    });

    it('sorts by year ascending', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $r2000 = Release::factory()->create(['year' => 2000]);
        $r1990 = Release::factory()->create(['year' => 1990]);
        $r2010 = Release::factory()->create(['year' => 2010]);
        $wishlist->items()->createMany([
            ['release_id' => $r2000->id],
            ['release_id' => $r1990->id],
            ['release_id' => $r2010->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?sort=year&order=asc')
            ->assertOk();

        expect($response->json('data.0.release.year'))->toBe(1990)
            ->and($response->json('data.1.release.year'))->toBe(2000)
            ->and($response->json('data.2.release.year'))->toBe(2010);
    });

    it('sorts by year descending when order=desc is passed', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $r2000 = Release::factory()->create(['year' => 2000]);
        $r1990 = Release::factory()->create(['year' => 1990]);
        $wishlist->items()->createMany([
            ['release_id' => $r2000->id],
            ['release_id' => $r1990->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?sort=year&order=desc')
            ->assertOk();

        expect($response->json('data.0.release.year'))->toBe(2000)
            ->and($response->json('data.1.release.year'))->toBe(1990);
    });

    it('filters items by artist matching the search query', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $radiohead = Release::factory()->create(['artist' => 'Radiohead', 'title' => 'OK Computer']);
        $boards = Release::factory()->create(['artist' => 'Boards of Canada', 'title' => 'Music Has the Right']);
        $wishlist->items()->createMany([
            ['release_id' => $radiohead->id],
            ['release_id' => $boards->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?q=radiohead')
            ->assertOk();

        expect($response->json('meta.total'))->toBe(1)
            ->and($response->json('data.0.release.artist'))->toBe('Radiohead');
    });

    it('filters items by title matching the search query', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $ok = Release::factory()->create(['artist' => 'Radiohead', 'title' => 'OK Computer']);
        $music = Release::factory()->create(['artist' => 'Boards of Canada', 'title' => 'Music Has the Right']);
        $wishlist->items()->createMany([
            ['release_id' => $ok->id],
            ['release_id' => $music->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?q=ok+computer')
            ->assertOk();

        expect($response->json('meta.total'))->toBe(1)
            ->and($response->json('data.0.release.title'))->toBe('OK Computer');
    });

    it('search is case-insensitive', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $release = Release::factory()->create(['artist' => 'Radiohead']);
        $wishlist->items()->create(['release_id' => $release->id]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?q=RADIOHEAD')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    });

    it('returns no items when the search query matches nothing', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        WishlistItem::factory()->count(2)->create(['wishlist_id' => $wishlist->id]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?q=zzznomatch')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    });

    it('rejects an invalid sort value', function (): void {
        $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?sort=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort'], 'error.fields');
    });

    it('rejects an invalid order value', function (): void {
        $this->actingAs($this->user)
            ->getJson('/api/v1/wishlist?order=random')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order'], 'error.fields');
    });
});

// ── store ────────────────────────────────────────────────────────────────────

describe('POST /wishlist/items', function (): void {
    it('adds a cached release to the wishlist and returns the item', function (): void {
        $release = Release::factory()->create();

        $this->actingAs($this->user)
            ->postJson('/api/v1/wishlist/items', ['discogs_id' => $release->discogs_id])
            ->assertCreated()
            ->assertJsonPath('data.release.id', $release->discogs_id);

        $this->assertDatabaseHas('wishlist_items', ['release_id' => $release->id]);
    });

    it('imports and adds a release from Discogs when not in local cache', function (): void {
        $this->fake->fakeRelease(249504, [
            'id' => 249504,
            'title' => 'The Dark Side of the Moon',
            'artists' => [['name' => 'Pink Floyd']],
            'year' => 1973,
            'images' => [],
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/wishlist/items', ['discogs_id' => 249504])
            ->assertCreated()
            ->assertJsonPath('data.release.id', 249504);

        $this->assertDatabaseHas('releases', ['discogs_id' => 249504]);
    });

    it('returns 422 when the release is already in the wishlist', function (): void {
        $release = Release::factory()->create();
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        WishlistItem::factory()->create(['wishlist_id' => $wishlist->id, 'release_id' => $release->id]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/wishlist/items', ['discogs_id' => $release->discogs_id])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.fields.discogs_id', ["Release {$release->discogs_id} is already in your wishlist."]);
    });

    it('returns 404 when the release does not exist on Discogs', function (): void {
        $this->fake->failWith(new DiscogsNotFoundException('Release not found on Discogs.'));

        $this->actingAs($this->user)
            ->postJson('/api/v1/wishlist/items', ['discogs_id' => 999999999])
            ->assertNotFound();
    });

    it('requires authentication', function (): void {
        $this->postJson('/api/v1/wishlist/items', [])->assertUnauthorized();
    });
});

// ── destroy ──────────────────────────────────────────────────────────────────

describe('DELETE /wishlist/items/{item}', function (): void {
    it('removes an item from the wishlist', function (): void {
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $item = WishlistItem::factory()->create(['wishlist_id' => $wishlist->id]);

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/wishlist/items/{$item->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('wishlist_items', ['id' => $item->id]);
    });

    it('returns 404 for an item belonging to another user', function (): void {
        $otherItem = WishlistItem::factory()->create();

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/wishlist/items/{$otherItem->id}")
            ->assertNotFound();
    });

    it('requires authentication', function (): void {
        $this->deleteJson('/api/v1/wishlist/items/1')->assertUnauthorized();
    });
});
