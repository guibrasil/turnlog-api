<?php

declare(strict_types=1);

use App\Models\AppleRevocation;
use App\Models\SocialAccount;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\TokenSigner;

const APPLE_USER = '001234.0123456789abcdef0123456789abcdef.0123';

/** @param array<string, mixed> $changes */
function appleToken(array $changes = [], ?string $signedBy = null): string
{
    return TokenSigner::sign([
        'iss' => 'https://appleid.apple.com',
        'aud' => 'com.guibrasil.turnlog.qa',
        'sub' => APPLE_USER,
        'nonce' => hash('sha256', 'the-nonce'),
        'email' => 'alex@example.com',
        'email_verified' => 'true',
        'iat' => now()->getTimestamp(),
        'exp' => now()->addDay()->getTimestamp(),
        ...$changes,
    ], signedBy: $signedBy);
}

/** @param array<string, mixed> $changes */
function signInWithApple(array $changes = []): TestResponse
{
    return test()->postJson('/api/v1/auth/apple', [
        'identity_token' => appleToken(),
        'authorization_code' => 'the-code',
        'nonce' => 'the-nonce',
        'device_name' => 'iPhone',
        ...$changes,
    ]);
}

/** @return array<string, mixed> */
function appleReply(string $refreshToken = 'refresh-1', string $userId = APPLE_USER): array
{
    return [
        'access_token' => 'access',
        'token_type' => 'Bearer',
        'expires_in' => 3600,
        'refresh_token' => $refreshToken,
        'id_token' => appleToken(['sub' => $userId]),
    ];
}

beforeEach(function (): void {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $this->privateKey);
    $this->publicKey = openssl_pkey_get_details($key)['key'];

    config(['services.apple' => [
        'client_id' => 'com.guibrasil.turnlog.qa',
        'team_id' => 'TEAM123456',
        'key_id' => 'KEY1234567',
        'private_key' => base64_encode($this->privateKey),
    ]]);

    $this->exchange = fn () => Http::response(appleReply());
    Http::preventStrayRequests();
    Http::fake([
        'appleid.apple.com/auth/keys' => fn () => Http::response(['keys' => [TokenSigner::publicKey()]]),
        'appleid.apple.com/auth/token' => fn (Request $request) => ($this->exchange)($request),
    ]);
});

it('returns the same session as an email code', function (): void {
    $this->travelTo('2026-12-27 10:00:00');

    $response = signInWithApple(['name' => 'Alex Doe'])->assertOk();

    $user = User::sole();
    $response->assertExactJson(['data' => [
        'token' => $response->json('data.token'),
        'is_new_user' => true,
        'user' => [
            'id' => $user->id,
            'name' => 'Alex Doe',
            'email' => 'alex@example.com',
            'picture_url' => null,
            'email_verified_at' => '2026-12-27T10:00:00Z',
            'providers' => ['email', 'apple'],
            'created_at' => '2026-12-27T10:00:00Z',
        ],
    ]]);
    $this->withToken($response->json('data.token'))->getJson('/api/v1/profile')->assertOk();
});

it('keeps the name from the first time, when Apple gives it', function (): void {
    signInWithApple(['name' => 'Alex Doe']);

    signInWithApple()->assertJsonPath('data.user.name', 'Alex Doe')->assertJsonPath('data.is_new_user', false);
    signInWithApple(['name' => 'Someone Else'])->assertJsonPath('data.user.name', 'Alex Doe');
});

it('shares one account with Google and email codes for the same email', function (): void {
    saveCode();
    $userId = verifyCode()->json('data.user.id');
    User::find($userId)->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => '1']);

    signInWithApple()->assertOk()
        ->assertJsonPath('data.user.id', $userId)
        ->assertJsonPath('data.user.providers', ['email', 'apple', 'google']);
});

it('opens a separate account for Hide My Email', function (): void {
    $user = User::factory()->create(['email' => 'alex@example.com']);
    $token = appleToken(['email' => 'x7k2@privaterelay.appleid.com', 'is_private_email' => 'true']);

    $response = signInWithApple(['identity_token' => $token])->assertOk()->assertJsonPath('data.is_new_user', true);

    expect($response->json('data.user.id'))->not->toBe($user->id)
        ->and($response->json('data.user.email'))->toBe('x7k2@privaterelay.appleid.com');
});

it('refuses an email that Apple has not verified', function (): void {
    User::factory()->create(['email' => 'alex@example.com']);

    signInWithApple(['identity_token' => appleToken(['email_verified' => 'false'])])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'email_not_verified');

    $this->assertDatabaseCount('social_accounts', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('refuses a token that is not valid for us, without asking Apple', function (Closure $token): void {
    signInWithApple(['identity_token' => $token()])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'identity_token_invalid');

    $this->assertDatabaseCount('users', 0);
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/auth/token'));
})->with([
    'expired' => [fn () => appleToken(['exp' => now()->subMinutes(2)->getTimestamp()])],
    'signed by someone else' => [fn () => appleToken(signedBy: 'key-2')],
    'for the real app' => [fn () => appleToken(['aud' => 'com.guibrasil.turnlog'])],
    'from Google' => [fn () => appleToken(['iss' => 'https://accounts.google.com'])],
    'another nonce' => [fn () => appleToken(['nonce' => hash('sha256', 'another')])],
    'a nonce that was not hashed' => [fn () => appleToken(['nonce' => 'the-nonce'])],
    'a nonce that is not text' => [fn () => appleToken(['nonce' => ['a']])],
    'no nonce' => [fn () => appleToken(['nonce' => null])],
]);

describe('the authorization code', function (): void {
    it('is exchanged with a secret that Apple can check', function (): void {
        $this->freezeSecond();

        signInWithApple()->assertOk();

        [$request] = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/auth/token'))->sole();
        expect($request->isForm())->toBeTrue()
            ->and($request->data())->toMatchArray([
                'client_id' => 'com.guibrasil.turnlog.qa',
                'code' => 'the-code',
                'grant_type' => 'authorization_code',
            ]);
        $headers = new stdClass;
        expect((array) JWT::decode($request['client_secret'], new Key($this->publicKey, 'ES256'), $headers))->toBe([
            'iss' => 'TEAM123456',
            'iat' => now()->getTimestamp(),
            'exp' => now()->addMinutes(5)->getTimestamp(),
            'aud' => 'https://appleid.apple.com',
            'sub' => 'com.guibrasil.turnlog.qa',
        ])->and($headers->kid)->toBe('KEY1234567');
    });

    it('gives a refresh token that is saved encrypted and never returned', function (): void {
        $response = signInWithApple()->assertOk();

        expect(SocialAccount::sole()->refresh_token)->toBe('refresh-1')
            ->and(DB::table('social_accounts')->value('refresh_token'))->not->toContain('refresh-1')
            ->and(SocialAccount::sole()->toArray())->not->toHaveKey('refresh_token')
            ->and($response->getContent())->not->toContain('refresh');
    });

    it('replaces the refresh token at each sign-in', function (): void {
        signInWithApple();
        $this->exchange = fn () => Http::response(appleReply('refresh-2'));

        signInWithApple()->assertOk();

        expect(SocialAccount::sole()->refresh_token)->toBe('refresh-2');
    });

    it('is identity_token_invalid when it is wrong, used or old', function (): void {
        $this->exchange = fn () => Http::response(['error' => 'invalid_grant'], 400);

        signInWithApple()->assertUnprocessable()->assertJsonPath('error.code', 'identity_token_invalid');

        $this->assertDatabaseCount('users', 0);
    });

    it('is identity_token_invalid when it belongs to someone else', function (): void {
        $this->exchange = fn () => Http::response(appleReply(userId: 'another-user'));

        signInWithApple()->assertUnprocessable()->assertJsonPath('error.code', 'identity_token_invalid');

        $this->assertDatabaseCount('users', 0);
    });
});

it('dates each sign-in, even when Apple gives the same refresh token', function (): void {
    $this->travelTo('2026-12-27 10:00:00');
    signInWithApple();
    $this->travelTo('2026-12-28 10:00:00');

    signInWithApple()->assertOk();

    expect(SocialAccount::sole()->updated_at->toDateTimeString())->toBe('2026-12-28 10:00:00');
});

it('forgets a waiting revocation when the same person signs up again', function (): void {
    foreach ([APPLE_USER, 'another-user'] as $appleUserId) {
        AppleRevocation::create([
            'apple_user_hash' => AppleRevocation::hashOf($appleUserId),
            'refresh_token' => "old-{$appleUserId}",
        ]);
    }

    signInWithApple()->assertOk()->assertJsonPath('data.is_new_user', true);

    expect(AppleRevocation::sole()->refresh_token)->toBe('old-another-user')
        ->and(SocialAccount::sole()->refresh_token)->toBe('refresh-1');
});

it('is sign_in_unavailable and saves nothing when Apple gives no refresh token', function (Closure $exchange): void {
    $this->exchange = $exchange;

    signInWithApple()->assertStatus(502)->assertJsonPath('error.code', 'sign_in_unavailable');

    $this->assertDatabaseCount('users', 0);
})->with([
    'no connection' => [fn () => throw new ConnectionException('Timed out')],
    'an error at Apple' => [fn () => Http::response('', 503)],
    'our settings are refused' => [fn () => Http::response(['error' => 'invalid_client'], 400)],
    'no refresh token' => [fn () => Http::response([...appleReply(), 'refresh_token' => null])],
    'no identity token' => [fn () => Http::response([...appleReply(), 'id_token' => null])],
    'not JSON' => [fn () => Http::response('<html>')],
]);

it('is sign_in_unavailable when a setting is missing or wrong', function (string $setting, ?string $value): void {
    config(["services.apple.{$setting}" => $value]);

    signInWithApple()->assertStatus(502)->assertJsonPath('error.code', 'sign_in_unavailable');
})->with([
    'no client id' => ['client_id', null],
    'no team id' => ['team_id', null],
    'no key id' => ['key_id', ''],
    'no private key' => ['private_key', null],
    'a private key that is not base64' => ['private_key', '-----BEGIN PRIVATE KEY-----'],
    'a private key that is not a key' => ['private_key', base64_encode('hello')],
    'a key of another type' => ['private_key', fn (): string => base64_encode(TokenSigner::privateKey())],
]);

it('is validation_failed when the request is incomplete', function (array $changes, string $field): void {
    signInWithApple($changes)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors([$field], 'error.fields');
})->with([
    'no token' => [['identity_token' => null], 'identity_token'],
    'no code' => [['authorization_code' => null], 'authorization_code'],
    'no nonce' => [['nonce' => null], 'nonce'],
    'a long name' => [['name' => str_repeat('a', 256)], 'name'],
    'no device name' => [['device_name' => null], 'device_name'],
]);

it('never writes tokens, codes or the private key in the log', function (Closure $exchange, string $logged): void {
    ini_set('zend.exception_ignore_args', '0');
    $this->exchange = $exchange;

    $log = logWrittenDuring(fn () => signInWithApple(['authorization_code' => 'c0de-483920'])->assertStatus(502));

    expect($log)->toContain($logged)
        ->not->toContain('eyJ')
        ->not->toContain('c0de')
        ->not->toContain('the-nonce')
        ->not->toContain(substr(base64_encode($this->privateKey), 0, 15));
})->with([
    'no connection' => [fn () => throw new ConnectionException('Timed out'), 'Could not connect'],
    'refused' => [fn () => Http::response(['error' => 'invalid_client'], 400), 'invalid_client'],
]);

it('limits the tries from one IP address', function (): void {
    foreach (range(1, 10) as $try) {
        signInWithApple(['identity_token' => 'hello'])->assertUnprocessable();
    }

    signInWithApple()->assertTooManyRequests();
});
