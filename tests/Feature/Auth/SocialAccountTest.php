<?php

declare(strict_types=1);

use App\Identity\GoogleIdentityProvider;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeIdentityProvider;

function signInWithFake(): TestResponse
{
    return test()->postJson('/api/v1/auth/google', ['id_token' => 'any', 'device_name' => 'iPhone']);
}

beforeEach(function (): void {
    $this->provider = new FakeIdentityProvider;
    $this->app->instance(GoogleIdentityProvider::class, $this->provider);
});

afterEach(fn () => SocialAccount::flushEventListeners());

it('creates one account the first time and opens it the next', function (): void {
    $first = signInWithFake()->assertOk()->assertJsonPath('data.is_new_user', true);

    signInWithFake()->assertOk()
        ->assertJsonPath('data.is_new_user', false)
        ->assertJsonPath('data.user.id', $first->json('data.user.id'));

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('social_accounts', 1);
});

it('links to the account that an email code created', function (): void {
    saveCode();
    $userId = verifyCode()->json('data.user.id');

    signInWithFake()->assertOk()
        ->assertJsonPath('data.is_new_user', false)
        ->assertJsonPath('data.user.id', $userId)
        ->assertJsonPath('data.user.providers', ['email', 'google']);

    $this->assertDatabaseCount('personal_access_tokens', 2);
});

it('leads an email code to the account that the provider created', function (): void {
    $userId = signInWithFake()->json('data.user.id');
    saveCode();

    verifyCode()->assertOk()->assertJsonPath('data.user.id', $userId)->assertJsonPath('data.is_new_user', false);
});

it('finds the account by user id when its email has changed or is no longer verified', function (?string $email): void {
    $userId = signInWithFake()->json('data.user.id');
    User::factory()->create(['email' => 'new@example.com']);
    $this->provider->is('google-1', $email);

    signInWithFake()->assertOk()
        ->assertJsonPath('data.user.id', $userId)
        ->assertJsonPath('data.user.email', 'alex@example.com');
})->with(['now the email of someone else' => 'new@example.com', 'not verified' => null]);

it('opens the same account for another provider account with the same verified email', function (): void {
    $userId = signInWithFake()->json('data.user.id');
    $this->provider->is('google-2', 'alex@example.com');

    signInWithFake()->assertOk()
        ->assertJsonPath('data.user.id', $userId)
        ->assertJsonPath('data.user.providers', ['email', 'google']);
});

it('does not open the account of an Apple user with the same user id', function (): void {
    $appleUser = User::factory()->create(['email' => 'sam@example.com']);
    $appleUser->socialAccounts()->create(['provider' => 'apple', 'provider_user_id' => 'google-1']);

    $response = signInWithFake()->assertOk()->assertJsonPath('data.user.email', 'alex@example.com');

    expect($response->json('data.user.id'))->not->toBe($appleUser->id)
        ->and($appleUser->tokens()->count())->toBe(0);
});

it('refuses an email that is not verified, and links and creates nothing', function (): void {
    $user = User::factory()->create(['email' => 'alex@example.com']);
    $this->provider->is('google-1', null);

    signInWithFake()->assertUnprocessable()->assertExactJson(['error' => [
        'code' => 'email_not_verified',
        'message' => 'The email address of this account is not verified.',
        'fields' => [],
    ]]);

    expect($user->tokens()->count())->toBe(0);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('social_accounts', 0);
});

it('confirms an older account, keeps its records and stops its earlier tokens', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'alex@example.com']);
    $collection = Collection::factory()->create(['user_id' => $user->id]);
    CollectionItem::factory()->create(['collection_id' => $collection->id]);
    $oldToken = $user->createToken('api')->plainTextToken;

    $newToken = signInWithFake()->assertOk()->assertJsonPath('data.user.id', $user->id)->json('data.token');

    $this->withToken($oldToken)->getJson('/api/v1/profile')->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $this->withToken($newToken)->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.collection_count', 1);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

it('saves the name only when the account has none', function (): void {
    signInWithFake()->assertJsonPath('data.user.name', null);

    $this->provider->is('google-1', 'alex@example.com', '  '.str_repeat('é', 300));
    signInWithFake()->assertJsonPath('data.user.name', str_repeat('é', 255));

    $this->provider->is('google-1', 'alex@example.com', 'Another Name');
    signInWithFake()->assertJsonPath('data.user.name', str_repeat('é', 255));
});

it('ignores a name of only spaces', function (): void {
    $this->provider->is('google-1', 'alex@example.com', '   ');

    signInWithFake()->assertJsonPath('data.user.name', null);
});

it('opens one account when two first sign-ins arrive together', function (): void {
    $done = false;
    SocialAccount::creating(function () use (&$done): void {
        if ($done === false) {
            $done = true;
            signInWithFake()->assertOk();
        }
    });

    signInWithFake()->assertOk();

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('social_accounts', 1);
});

it('saves nothing when signing in fails halfway', function (): void {
    Schema::rename('personal_access_tokens', 'moved_tokens');

    signInWithFake()->assertInternalServerError();

    Schema::rename('moved_tokens', 'personal_access_tokens');
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('social_accounts', 0);
});

it('deletes unused tokens after signing in', function (): void {
    $this->travel(-181)->days();
    User::factory()->create()->createToken('old phone');
    $this->travelBack();

    signInWithFake()->assertOk();

    $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'old phone']);
});

it('deletes the link with the account', function (): void {
    signInWithFake();

    User::sole()->delete();

    $this->assertDatabaseCount('social_accounts', 0);
});
