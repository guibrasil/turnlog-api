<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Exceptions\Discogs\DiscogsNotFoundException;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

beforeEach(function (): void {
    $this->user = User::factory()->create();
});

// ── index ────────────────────────────────────────────────────────────────────

describe('GET /collection', function (): void {
    it('returns paginated items with release data embedded', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        CollectionItem::factory()->count(3)->create(['collection_id' => $collection->id]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/collection')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'added_at', 'release' => ['id', 'title', 'artist', 'year', 'cover_url']]],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 3);
    });

    it('auto-creates a collection and returns empty data for a new user', function (): void {
        $this->actingAs($this->user)
            ->getJson('/api/v1/collection')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);

        $this->assertDatabaseHas('collections', ['user_id' => $this->user->id]);
    });

    it('requires authentication', function (): void {
        $this->getJson('/api/v1/collection')->assertUnauthorized();
    });
});

// ── index — sort & search ────────────────────────────────────────────────────

describe('GET /collection — sort & search', function (): void {
    it('defaults to newest-first (added_at desc) with no params', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $first = CollectionItem::factory()->create([
            'collection_id' => $collection->id,
            'created_at' => now()->subMinute(),
        ]);
        $second = CollectionItem::factory()->create(['collection_id' => $collection->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/collection')
            ->assertOk();

        expect($response->json('data.0.id'))->toBe($second->id)
            ->and($response->json('data.1.id'))->toBe($first->id);
    });

    it('sorts by artist alphabetically', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $releaseC = Release::factory()->create(['artist' => 'Caribou']);
        $releaseA = Release::factory()->create(['artist' => 'Arca']);
        $releaseB = Release::factory()->create(['artist' => 'Bicep']);
        $collection->items()->createMany([
            ['release_id' => $releaseC->id],
            ['release_id' => $releaseA->id],
            ['release_id' => $releaseB->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/collection?sort=artist')
            ->assertOk();

        expect($response->json('data.0.release.artist'))->toBe('Arca')
            ->and($response->json('data.1.release.artist'))->toBe('Bicep')
            ->and($response->json('data.2.release.artist'))->toBe('Caribou');
    });

    it('sorts by year ascending', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $r2000 = Release::factory()->create(['year' => 2000]);
        $r1990 = Release::factory()->create(['year' => 1990]);
        $r2010 = Release::factory()->create(['year' => 2010]);
        $collection->items()->createMany([
            ['release_id' => $r2000->id],
            ['release_id' => $r1990->id],
            ['release_id' => $r2010->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/collection?sort=year&order=asc')
            ->assertOk();

        expect($response->json('data.0.release.year'))->toBe(1990)
            ->and($response->json('data.1.release.year'))->toBe(2000)
            ->and($response->json('data.2.release.year'))->toBe(2010);
    });

    it('sorts by year descending when order=desc is passed', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $r2000 = Release::factory()->create(['year' => 2000]);
        $r1990 = Release::factory()->create(['year' => 1990]);
        $collection->items()->createMany([
            ['release_id' => $r2000->id],
            ['release_id' => $r1990->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/collection?sort=year&order=desc')
            ->assertOk();

        expect($response->json('data.0.release.year'))->toBe(2000)
            ->and($response->json('data.1.release.year'))->toBe(1990);
    });

    it('filters items by artist matching the search query', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $radiohead = Release::factory()->create(['artist' => 'Radiohead', 'title' => 'OK Computer']);
        $boards = Release::factory()->create(['artist' => 'Boards of Canada', 'title' => 'Music Has the Right']);
        $collection->items()->createMany([
            ['release_id' => $radiohead->id],
            ['release_id' => $boards->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/collection?q=radiohead')
            ->assertOk();

        expect($response->json('meta.total'))->toBe(1)
            ->and($response->json('data.0.release.artist'))->toBe('Radiohead');
    });

    it('filters items by title matching the search query', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $ok = Release::factory()->create(['artist' => 'Radiohead', 'title' => 'OK Computer']);
        $music = Release::factory()->create(['artist' => 'Boards of Canada', 'title' => 'Music Has the Right']);
        $collection->items()->createMany([
            ['release_id' => $ok->id],
            ['release_id' => $music->id],
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/collection?q=ok+computer')
            ->assertOk();

        expect($response->json('meta.total'))->toBe(1)
            ->and($response->json('data.0.release.title'))->toBe('OK Computer');
    });

    it('search is case-insensitive', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $release = Release::factory()->create(['artist' => 'Radiohead']);
        $collection->items()->create(['release_id' => $release->id]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/collection?q=RADIOHEAD')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    });

    it('returns all items when the search query matches nothing', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        CollectionItem::factory()->count(2)->create(['collection_id' => $collection->id]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/collection?q=zzznomatch')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    });

    it('rejects an invalid sort value', function (): void {
        $this->actingAs($this->user)
            ->getJson('/api/v1/collection?sort=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort'], 'error.fields');
    });

    it('rejects an invalid order value', function (): void {
        $this->actingAs($this->user)
            ->getJson('/api/v1/collection?order=random')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order'], 'error.fields');
    });
});

// ── store ────────────────────────────────────────────────────────────────────

describe('POST /collection/items', function (): void {
    it('adds a release to the collection and returns the item', function (): void {
        $release = Release::factory()->create();

        $this->actingAs($this->user)
            ->postJson('/api/v1/collection/items', ['discogs_id' => $release->discogs_id])
            ->assertCreated()
            ->assertJsonPath('data.release.id', $release->discogs_id);

        $this->assertDatabaseHas('collection_items', [
            'release_id' => $release->id,
        ]);
    });

    it('returns 404 when the release does not exist on Discogs', function (): void {
        $fake = new FakeDiscogsClient;
        $fake->failWith(new DiscogsNotFoundException('Release not found on Discogs.'));
        $this->app->instance(DiscogsClient::class, $fake);

        $this->actingAs($this->user)
            ->postJson('/api/v1/collection/items', ['discogs_id' => 999999999])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
    });

    it('imports and adds a release from Discogs when not in local cache', function (): void {
        $fake = new FakeDiscogsClient;
        $fake->fakeRelease(249504, [
            'id' => 249504,
            'title' => 'The Dark Side of the Moon',
            'year' => 1973,
            'artists' => [['name' => 'Pink Floyd']],
            'images' => [],
        ]);
        $this->app->instance(DiscogsClient::class, $fake);

        $this->actingAs($this->user)
            ->postJson('/api/v1/collection/items', ['discogs_id' => 249504])
            ->assertCreated()
            ->assertJsonPath('data.release.id', 249504);

        $this->assertDatabaseHas('releases', ['discogs_id' => 249504]);
    });

    it('returns 422 when the release is already in the collection', function (): void {
        $release = Release::factory()->create();
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        CollectionItem::factory()->create([
            'collection_id' => $collection->id,
            'release_id' => $release->id,
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/collection/items', ['discogs_id' => $release->discogs_id])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.fields.discogs_id', ["Release {$release->discogs_id} is already in your collection."]);
    });

    it('removes the wishlist item when wishlist_item_id is provided', function (): void {
        $release = Release::factory()->create();
        $wishlist = Wishlist::factory()->create(['user_id' => $this->user->id]);
        $wishlistItem = WishlistItem::factory()->create([
            'wishlist_id' => $wishlist->id,
            'release_id' => $release->id,
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/collection/items', [
                'discogs_id' => $release->discogs_id,
                'wishlist_item_id' => $wishlistItem->id,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('collection_items', ['release_id' => $release->id]);
        $this->assertDatabaseMissing('wishlist_items', ['id' => $wishlistItem->id]);
    });

    it('rolls back if the wishlist_item_id belongs to another user', function (): void {
        $release = Release::factory()->create();
        $otherWishlistItem = WishlistItem::factory()->create(['release_id' => $release->id]);

        $this->actingAs($this->user)
            ->postJson('/api/v1/collection/items', [
                'discogs_id' => $release->discogs_id,
                'wishlist_item_id' => $otherWishlistItem->id,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('collection_items', ['release_id' => $release->id]);
        $this->assertDatabaseHas('wishlist_items', ['id' => $otherWishlistItem->id]);
    });

    it('requires authentication', function (): void {
        $this->postJson('/api/v1/collection/items', [])->assertUnauthorized();
    });
});

// ── destroy ──────────────────────────────────────────────────────────────────

describe('DELETE /collection/items/{item}', function (): void {
    it('removes an item from the collection', function (): void {
        $collection = Collection::factory()->create(['user_id' => $this->user->id]);
        $item = CollectionItem::factory()->create(['collection_id' => $collection->id]);

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/collection/items/{$item->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('collection_items', ['id' => $item->id]);
    });

    it('returns 404 for an item belonging to another user', function (): void {
        $otherItem = CollectionItem::factory()->create();

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/collection/items/{$otherItem->id}")
            ->assertNotFound();
    });

    it('requires authentication', function (): void {
        $this->deleteJson('/api/v1/collection/items/1')->assertUnauthorized();
    });
});
