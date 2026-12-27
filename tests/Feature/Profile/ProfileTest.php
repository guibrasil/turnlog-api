<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\Hash;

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

    it('updates the email', function (): void {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com');

        expect($user->fresh()->email)->toBe('new@example.com');
    });

    it('updates the password', function (): void {
        $user = User::factory()->create(['password' => Hash::make('oldpassword')]);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', [
                'current_password' => 'oldpassword',
                'password' => 'newpassword',
                'password_confirmation' => 'newpassword',
            ])
            ->assertOk();

        expect(Hash::check('newpassword', $user->fresh()->password))->toBeTrue();
    });

    it('rejects a password update when current_password is wrong', function (): void {
        $user = User::factory()->create(['password' => Hash::make('correctpassword')]);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', [
                'current_password' => 'wrongpassword',
                'password' => 'newpassword',
                'password_confirmation' => 'newpassword',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password'], 'error.fields');
    });

    it('rejects a password update without current_password', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', [
                'password' => 'newpassword',
                'password_confirmation' => 'newpassword',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password'], 'error.fields');
    });

    it('rejects an email already taken by another user', function (): void {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['email' => 'taken@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'], 'error.fields');
    });

    it('allows keeping the same email', function (): void {
        $user = User::factory()->create(['email' => 'mine@example.com']);

        $this->actingAs($user)
            ->patchJson('/api/v1/profile', ['email' => 'mine@example.com'])
            ->assertOk();
    });

    it('requires authentication', function (): void {
        $this->patchJson('/api/v1/profile', ['name' => 'Ghost'])->assertUnauthorized();
    });
});
