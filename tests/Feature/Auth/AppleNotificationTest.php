<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\ProfilePictureStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\TokenSigner;

/**
 * @param  array<string, mixed>  $event
 * @param  array<string, mixed>  $claims
 */
function notification(array $event = [], array $claims = [], ?string $signedBy = null): string
{
    return TokenSigner::sign([
        'iss' => 'https://appleid.apple.com',
        'aud' => 'com.guibrasil.turnlog.qa',
        'iat' => now()->getTimestamp(),
        'jti' => 'one',
        'events' => ['type' => 'consent-revoked', 'sub' => 'apple-1', 'event_time' => now()->getTimestamp(), ...$event],
        ...$claims,
    ], signedBy: $signedBy);
}

function notify(#[SensitiveParameter] mixed $payload): TestResponse
{
    return test()->postJson('/api/v1/auth/apple/notifications', ['payload' => $payload]);
}

beforeEach(function (): void {
    $this->travelTo('2026-12-28 10:00:00');
    config(['services.apple.client_id' => 'com.guibrasil.turnlog.qa']);
    $this->keys = fn () => Http::response(['keys' => [TokenSigner::publicKey()]]);
    Http::preventStrayRequests();
    Http::fake(['appleid.apple.com/auth/keys' => fn () => ($this->keys)()]);

    // An account with one album, two devices and an Apple sign-in from an hour ago.
    $this->collector = function (string $email = 'alex@example.com', string $appleUserId = 'apple-1'): User {
        $user = User::factory()->create(['email' => $email]);
        CollectionItem::factory()->for(Collection::factory()->for($user))->create();
        $user->socialAccounts()->create([
            'provider' => 'apple',
            'provider_user_id' => $appleUserId,
            'refresh_token' => 'refresh-1',
        ]);
        $user->createToken('iPhone');
        $user->createToken('iPad');
        $this->travel(1)->hour();

        return $user;
    };
});

describe('someone stops using Apple with Turnlog', function (): void {
    it('signs out every device and keeps the account and its records', function (string $email): void {
        $user = ($this->collector)($email);

        notify(notification())->assertOk()->assertContent('');

        expect($user->tokens()->count())->toBe(0)
            ->and($user->collectionItems()->count())->toBe(1)
            ->and(SocialAccount::sole())->refresh_token->toBeNull()->provider_user_id->toBe('apple-1');
    })->with(['alex@example.com', 'x7k2@privaterelay.appleid.com']);

    it('leaves Apple out of the ways to sign in, until the next Apple sign-in', function (): void {
        $user = ($this->collector)();
        $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'google-1']);
        expect($user->providers())->toBe(['email', 'apple', 'google']);

        notify(notification())->assertOk();
        expect($user->providers())->toBe(['email', 'google']);

        SocialAccount::where('provider', 'apple')->sole()->update(['refresh_token' => 'refresh-2']);
        expect($user->providers())->toBe(['email', 'apple', 'google']);
    });
});

describe('someone deletes their Apple Account', function (): void {
    it('deletes the account when nothing else can open it', function (string $type): void {
        ($this->collector)('x7k2@privaterelay.appleid.com');
        $other = ($this->collector)('sam@example.com', 'apple-2');
        $pictures = Storage::disk(ProfilePictureStore::DISK);
        User::pluck('id')->each(fn (int $id): bool => $pictures->put("{$id}/picture.jpg", 'picture'));

        notify(notification(['type' => $type]))->assertOk();

        expect(User::sole()->id)->toBe($other->id)
            ->and($pictures->allFiles())->toBe(["{$other->id}/picture.jpg"])
            ->and($other->tokens()->count())->toBe(2)
            ->and($other->collectionItems()->count())->toBe(1);
        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->assertDatabaseCount('collection_items', 1);
        // Apple has already ended this sign-in.
        $this->assertDatabaseCount('apple_revocations', 0);
    })->with(['account-deleted', 'account-delete']);

    it('keeps an account that an email code or Google can still open', function (string $email, bool $hasGoogle): void {
        $user = ($this->collector)($email);
        if ($hasGoogle) {
            $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'google-1']);
        }

        notify(notification(['type' => 'account-deleted']))->assertOk();

        expect($user->collectionItems()->count())->toBe(1)
            ->and($user->tokens()->count())->toBe(0)
            ->and($user->socialAccounts()->where('provider', 'apple')->count())->toBe(0)
            ->and($user->providers())->toBe($hasGoogle ? ['email', 'google'] : ['email']);
    })->with([
        'a normal address' => ['alex@example.com', false],
        'Hide My Email and Google' => ['x7k2@privaterelay.appleid.com', true],
        'an address that only looks like Hide My Email' => ['x@privaterelay.appleid.com.example.com', false],
    ]);

    it('still works just after the same person stopped using Apple with Turnlog', function (): void {
        ($this->collector)('x7k2@privaterelay.appleid.com');
        $deletion = notification(['type' => 'account-deleted']);
        $this->travel(5)->seconds();

        notify(notification())->assertOk();
        notify($deletion)->assertOk();

        $this->assertDatabaseCount('users', 0);
    });
});

it('changes nothing', function (array $event): void {
    $user = ($this->collector)('x7k2@privaterelay.appleid.com');

    notify(notification($event))->assertOk();

    expect($user->tokens()->count())->toBe(2)
        ->and(SocialAccount::sole()->refresh_token)->toBe('refresh-1');
})->with([
    'when email forwarding stops' => [['type' => 'email-disabled', 'email' => 'x7k2@privaterelay.appleid.com']],
    'when email forwarding starts' => [['type' => 'email-enabled', 'email' => 'x7k2@privaterelay.appleid.com']],
    'for an event we do not know' => [['type' => 'something-new']],
    'for someone we do not know' => [['sub' => 'apple-9']],
    'for a Google account with the same id' => [['sub' => 'google-1']],
]);

it('ignores an event from before the latest Apple sign-in', function (string $type): void {
    $event = notification(['type' => $type]);
    $user = ($this->collector)('x7k2@privaterelay.appleid.com');
    $this->travel(-30)->minutes();
    SocialAccount::sole()->touch();

    notify($event)->assertOk();

    expect($user->tokens()->count())->toBe(2)->and(SocialAccount::sole()->refresh_token)->toBe('refresh-1');
})->with(['consent-revoked', 'account-deleted']);

it('can receive the same event twice', function (string $type): void {
    ($this->collector)('x7k2@privaterelay.appleid.com');
    $event = notification(['type' => $type]);

    notify($event)->assertOk();
    notify($event)->assertOk();
})->with(['consent-revoked', 'account-deleted']);

it('reads every form of the event that Apple may send', function (Closure $claims): void {
    $user = ($this->collector)();

    notify(notification(claims: $claims()))->assertOk();

    expect($user->tokens()->count())->toBe(0);
})->with([
    'as text' => [fn () => ['events' => json_encode(['type' => 'consent-revoked', 'sub' => 'apple-1', 'event_time' => now()->getTimestamp()])]],
    'in milliseconds' => [fn () => ['events' => ['type' => 'consent-revoked', 'sub' => 'apple-1', 'event_time' => now()->getTimestampMs()]]],
    'without its own time' => [fn () => ['events' => ['type' => 'consent-revoked', 'sub' => 'apple-1']]],
]);

it('understands milliseconds when the event is old', function (): void {
    $time = now()->subDay()->getTimestampMs();
    $user = ($this->collector)();

    notify(notification(['event_time' => $time]))->assertOk();

    expect($user->tokens()->count())->toBe(2);
});

it('refuses a notification that is not from Apple or not for us', function (Closure $payload): void {
    $user = ($this->collector)();

    notify($payload())->assertUnprocessable()->assertJsonPath('error.code', 'identity_token_invalid');

    expect($user->tokens()->count())->toBe(2)->and(SocialAccount::sole()->refresh_token)->toBe('refresh-1');
})->with([
    'signed by someone else' => [fn () => notification(signedBy: 'key-2')],
    'altered' => [function (): string {
        [$header, , $signature] = explode('.', notification(['sub' => 'apple-9']));

        return implode('.', [$header, explode('.', notification())[1], $signature]);
    }],
    'for another app' => [fn () => notification(claims: ['aud' => 'com.guibrasil.turnlog'])],
    'from Google' => [fn () => notification(claims: ['iss' => 'https://accounts.google.com'])],
    'expired' => [fn () => notification(claims: ['exp' => now()->subHour()->getTimestamp()])],
    'an identity token' => [fn () => notification(claims: ['events' => null, 'sub' => 'apple-1', 'exp' => now()->addHour()->getTimestamp()])],
    'without a type' => [fn () => notification(['type' => null])],
    'without a person' => [fn () => notification(['sub' => null])],
    'without any time' => [fn () => notification(['event_time' => null], ['iat' => null])],
    'events that are not readable' => [fn () => notification(claims: ['events' => '{'])],
    'not a token' => [fn () => 'hello'],
]);

it('is validation_failed without a payload', function (mixed $payload): void {
    notify($payload)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
})->with(['none' => null, 'a list' => [['a']]]);

it('is an error when the keys of Apple are not available, so nothing looks received', function (): void {
    $user = ($this->collector)();
    $this->keys = fn () => throw new ConnectionException('Timed out');

    notify(notification())->assertStatus(502);

    expect($user->tokens()->count())->toBe(2);
});

it('is not stopped by the limit for signing in', function (): void {
    foreach (range(1, 11) as $try) {
        $this->postJson('/api/v1/auth/google', []);
    }

    notify(notification())->assertOk();
});

it('has a limit of its own', function (): void {
    foreach (range(1, 300) as $try) {
        notify(null);
    }

    notify(notification())->assertTooManyRequests();
});
