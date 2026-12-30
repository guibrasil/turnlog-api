<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

it('returns the authenticated user profile with zero counts for a new user', function (): void {
    $user = User::factory()->create(['name' => 'Gui', 'email' => 'gui@example.com']);

    $this->actingAs($user)
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'collection_count', 'wishlist_count']])
        ->assertJsonPath('data.name', 'Gui')
        ->assertJsonPath('data.email', 'gui@example.com')
        ->assertJsonPath('data.collection_count', 0)
        ->assertJsonPath('data.wishlist_count', 0);
});

it('returns correct collection and wishlist counts', function (): void {
    $user = User::factory()->create();
    $collection = Collection::factory()->create(['user_id' => $user->id]);
    CollectionItem::factory()->count(5)->create(['collection_id' => $collection->id]);
    $wishlist = Wishlist::factory()->create(['user_id' => $user->id]);
    WishlistItem::factory()->count(3)->create(['wishlist_id' => $wishlist->id]);

    $this->actingAs($user)
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.collection_count', 5)
        ->assertJsonPath('data.wishlist_count', 3);
});

it('does not expose password or remember_token', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/profile')->assertOk();

    expect($response->json('data'))->not->toHaveKeys(['password', 'remember_token']);
});

it('requires authentication', function (): void {
    $this->getJson('/api/v1/profile')->assertUnauthorized();
});

describe('PATCH /profile', function (): void {
    it('updates the name', function (): void {
        $user = User::factory()->create(['name' => 'Old Name']);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name');

        expect($user->fresh()->name)->toBe('New Name');
    });

    it('returns the user of the session with the two counts', function (): void {
        $this->travelTo('2026-12-27 10:00:00');
        $user = User::factory()->create(['email' => 'alex@example.com']);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['name' => 'Alex'])
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => 'Alex',
                'email' => 'alex@example.com',
                'picture_url' => null,
                'email_verified_at' => '2026-12-27T10:00:00Z',
                'providers' => ['email'],
                'created_at' => '2026-12-27T10:00:00Z',
                'collection_count' => 0,
                'wishlist_count' => 0,
            ]]);
    });

    it('refuses to change the email, and then changes nothing', function (string $email): void {
        $user = User::factory()->create(['name' => 'Alex', 'email' => 'alex@example.com']);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['name' => 'Sam', 'email' => $email])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors(['email'], 'error.fields');

        expect($user->fresh())->name->toBe('Alex')->email->toBe('alex@example.com');
    })->with(['another email' => 'new@example.com', 'the same email' => 'alex@example.com']);

    it('ignores a password', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['name' => 'Alex', 'password' => 'new-password'])
            ->assertOk();

        expect($user->fresh()->password)->toBeNull();
    });

    it('needs a name', function (mixed $name): void {
        $user = User::factory()->create(['name' => 'Alex']);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'], 'error.fields');

        expect($user->fresh()->name)->toBe('Alex');
    })->with(['none' => null, 'only spaces' => '   ', 'too long' => str_repeat('a', 256), 'a list' => [['Alex']]]);

    it('requires authentication', function (): void {
        $this->patchJson('/api/v1/profile', ['name' => 'Ghost'])->assertUnauthorized();
    });
});
