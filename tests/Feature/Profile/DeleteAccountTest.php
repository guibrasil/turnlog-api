<?php

declare(strict_types=1);

use App\Identity\GoogleIdentityProvider;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\EmailCode;
use App\Models\Play;
use App\Models\Release;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\FakeIdentityProvider;

/** An account with something in every table that can hold personal data. */
function accountWithEverything(string $email = 'alex@example.com'): User
{
    $user = User::factory()->create(['email' => $email]);
    CollectionItem::factory()->count(2)->for(Collection::factory()->for($user))->has(Play::factory()->count(2))->create();
    WishlistItem::factory()->for(Wishlist::factory()->for($user))->create();
    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => "google-{$email}"]);
    $user->createToken('iPad');
    saveCode($email);
    DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => 'old']);

    return $user;
}

function deleteAccount(User $user): TestResponse
{
    $token = $user->createToken('iPhone')->plainTextToken;

    return test()->withToken($token)->deleteJson('/api/v1/profile');
}

/** @return array<string, int> */
function rowsInEveryTable(): array
{
    return collect([
        'users', 'personal_access_tokens', 'email_codes', 'password_reset_tokens', 'social_accounts',
        'collections', 'collection_items', 'plays', 'wishlists', 'wishlist_items',
    ])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();
}

it('deletes everything about the collector', function (): void {
    $user = accountWithEverything();
    expect(rowsInEveryTable())->each->toBeGreaterThan(0);

    deleteAccount($user)->assertNoContent();

    expect(rowsInEveryTable())->each->toBe(0);
});

it('keeps the shared albums', function (): void {
    $user = accountWithEverything();

    deleteAccount($user)->assertNoContent();

    expect(Release::count())->toBe(3);
});

it('changes nothing for other collectors', function (): void {
    accountWithEverything('sam@example.com');
    $before = rowsInEveryTable();

    deleteAccount(accountWithEverything())->assertNoContent();

    expect(rowsInEveryTable())->toBe($before)
        ->and(User::sole()->email)->toBe('sam@example.com');
});

it('stops every token at once', function (): void {
    $user = User::factory()->create();
    $phone = $user->createToken('iPhone')->plainTextToken;
    $tablet = $user->createToken('iPad')->plainTextToken;

    $this->withToken($phone)->deleteJson('/api/v1/profile')->assertNoContent();

    foreach ([$phone, $tablet] as $token) {
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/profile')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }
});

it('starts an empty account when the same email signs up again', function (): void {
    $user = accountWithEverything();
    deleteAccount($user)->assertNoContent();
    saveCode();
    $this->app['auth']->forgetGuards();

    $session = verifyCode()->assertOk()->assertJsonPath('data.is_new_user', true);

    expect($session->json('data.user.id'))->not->toBe($user->id);
    $this->withToken($session->json('data.token'))->getJson('/api/v1/profile')
        ->assertJsonPath('data.name', null)
        ->assertJsonPath('data.providers', ['email'])
        ->assertJsonPath('data.collection_count', 0)
        ->assertJsonPath('data.wishlist_count', 0);
});

it('deletes nothing when a step fails', function (): void {
    $user = accountWithEverything();
    $token = $user->createToken('iPhone')->plainTextToken;
    $before = rowsInEveryTable();
    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with(plainSql($query->sql), 'delete from "users"')) {
            throw new RuntimeException('The database stopped.');
        }
    });

    $this->withToken($token)->deleteJson('/api/v1/profile')->assertServerError();

    expect(rowsInEveryTable())->toBe($before);
});

it('answers the same to a second deletion that was already accepted', function (): void {
    $user = accountWithEverything();
    $this->actingAs($user);

    $this->deleteJson('/api/v1/profile')->assertNoContent();
    $this->deleteJson('/api/v1/profile')->assertNoContent();
});

it('requires authentication', function (): void {
    $this->deleteJson('/api/v1/profile')->assertUnauthorized();
});

describe('a sign-in while the account is being deleted', function (): void {
    beforeEach(function (): void {
        $this->app->instance(GoogleIdentityProvider::class, new FakeIdentityProvider);
        $this->user = User::factory()->create(['email' => 'alex@example.com']);

        // Deletes the account just after the sign-in has found it, and keeps it
        // deleted when the sign-in goes back, as another connection would.
        $this->deleteAfterReading = function (string $model): void {
            $delete = fn () => User::whereKey($this->user->id)->delete();
            $isDeleted = false;
            Event::listen("eloquent.retrieved: {$model}", function () use ($delete, &$isDeleted): void {
                $isDeleted = $isDeleted || $delete() === 1;
            });
            Event::listen(TransactionRolledBack::class, function () use ($delete, &$isDeleted): void {
                $isDeleted && $delete();
            });
        };
    });

    it('opens a new account instead', function (string $model, bool $isLinked): void {
        if ($isLinked) {
            $this->user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'google-1']);
        }
        ($this->deleteAfterReading)($model);

        $session = $this->postJson('/api/v1/auth/google', ['id_token' => 'token', 'device_name' => 'iPhone'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true);

        expect($session->json('data.user.id'))->not->toBe($this->user->id)
            ->and(PersonalAccessToken::sole()->tokenable_id)->toBe($session->json('data.user.id'));
    })->with([
        'found by its Google account' => [SocialAccount::class, true],
        'found by its email' => [User::class, false],
    ]);

    it('leaves no token behind after an email code', function (): void {
        saveCode();
        ($this->deleteAfterReading)(User::class);

        verifyCode()->assertOk()->assertJsonPath('data.is_new_user', true);

        expect(PersonalAccessToken::sole()->tokenable_id)->toBe(User::sole()->id)->not->toBe($this->user->id)
            ->and(EmailCode::sole()->used_at)->not->toBeNull();
    });
});

/** When this fails, decide what deleting an account does with the new table, then add it here. */
it('knows every table that can point to a collector', function (): void {
    $tables = collect(Schema::getTableListing(schemaQualified: false))
        ->filter(fn (string $table): bool => array_intersect(
            Schema::getColumnListing($table),
            ['user_id', 'email', 'tokenable_id', 'ip_address'],
        ) !== [])
        ->sort()->values()->all();

    expect($tables)->toBe([
        'collections',
        'email_codes',
        'password_reset_tokens',
        'personal_access_tokens',
        'sessions', // Stays empty: the API opens no web sessions.
        'social_accounts',
        'users',
        'wishlists',
    ]);
});
