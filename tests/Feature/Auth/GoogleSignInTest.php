<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\TokenSigner;

/** @param array<string, mixed> $changes */
function googleToken(array $changes = [], ?string $signedBy = null): string
{
    return TokenSigner::sign([
        'iss' => 'https://accounts.google.com',
        'aud' => 'turnlog-qa',
        'sub' => '10769150350006150715113082367',
        'email' => 'alex@example.com',
        'email_verified' => true,
        'name' => 'Alex Doe',
        'iat' => now()->getTimestamp(),
        'exp' => now()->addHour()->getTimestamp(),
        ...$changes,
    ], signedBy: $signedBy);
}

function signInWithGoogle(#[SensitiveParameter] string $token, array $changes = []): TestResponse
{
    return test()->postJson('/api/v1/auth/google', ['id_token' => $token, 'device_name' => 'iPhone', ...$changes]);
}

beforeEach(function (): void {
    config(['services.google.client_ids' => ['turnlog-qa', 'turnlog-qa-android']]);
    Http::preventStrayRequests();
    $this->keys = Http::response(['keys' => [TokenSigner::publicKey()]]);
    Http::fake(['www.googleapis.com/oauth2/v3/certs' => fn () => value($this->keys)]);
});

it('returns the same session as an email code', function (): void {
    $this->travelTo('2026-12-27 10:00:00');

    $response = signInWithGoogle(googleToken())->assertOk();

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
            'providers' => ['email', 'google'],
            'created_at' => '2026-12-27T10:00:00Z',
        ],
    ]]);
    $this->withToken($response->json('data.token'))->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.providers', ['email', 'google']);
    expect($user->tokens()->sole()->name)->toBe('iPhone');
});

it('saves the email in lowercase', function (): void {
    $user = User::factory()->create(['email' => 'alex@example.com']);

    signInWithGoogle(googleToken(['email' => 'Alex@Example.com']))->assertOk()->assertJsonPath('data.user.id', $user->id);
});

it('refuses a token that is not valid for us', function (Closure $token): void {
    signInWithGoogle($token())->assertUnprocessable()->assertExactJson(['error' => [
        'code' => 'identity_token_invalid',
        'message' => 'This sign-in could not be confirmed. Please try again.',
        'fields' => [],
    ]]);

    $this->assertDatabaseCount('users', 0);
})->with([
    'expired' => [fn () => googleToken(['exp' => now()->subMinutes(2)->getTimestamp()])],
    'signed by someone else' => [fn () => googleToken(signedBy: 'key-2')],
    'for the real app' => [fn () => googleToken(['aud' => 'turnlog'])],
    'from Apple' => [fn () => googleToken(['iss' => 'https://appleid.apple.com'])],
    'not a token' => [fn () => 'hello'],
]);

it('refuses an email that Google has not verified', function (array $changes): void {
    User::factory()->create(['email' => 'alex@example.com']);

    signInWithGoogle(googleToken($changes))->assertUnprocessable()->assertJsonPath('error.code', 'email_not_verified');

    $this->assertDatabaseCount('social_accounts', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with([
    'false' => [['email_verified' => false]],
    'false as text' => [['email_verified' => 'false']],
    'a number' => [['email_verified' => 1]],
    'missing' => [['email_verified' => null]],
    'no email' => [['email' => null]],
    'a lookalike email' => [['email' => 'aléx@example.com']],
]);

it('ignores an email sent by the app', function (): void {
    $other = User::factory()->create(['email' => 'sam@example.com']);

    signInWithGoogle(googleToken(['email_verified' => false]), ['email' => 'sam@example.com', 'email_verified' => true])
        ->assertUnprocessable();

    expect($other->tokens()->count())->toBe(0);
});

it('is validation_failed when the request is incomplete', function (array $changes, string $field): void {
    signInWithGoogle(googleToken(), $changes)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors([$field], 'error.fields');
})->with([
    'no token' => [['id_token' => null], 'id_token'],
    'a list as token' => [['id_token' => ['a']], 'id_token'],
    'a huge token' => [['id_token' => str_repeat('a', 8193)], 'id_token'],
    'no device name' => [['device_name' => null], 'device_name'],
]);

it('is sign_in_unavailable when Google cannot be reached', function (): void {
    $this->keys = fn () => throw new ConnectionException('Timed out');

    signInWithGoogle(googleToken())->assertStatus(502)->assertExactJson(['error' => [
        'code' => 'sign_in_unavailable',
        'message' => 'This way to sign in is not available right now. Please try again later.',
        'fields' => [],
    ]]);
});

it('is sign_in_unavailable when no client id is set', function (): void {
    config(['services.google.client_ids' => []]);

    signInWithGoogle(googleToken())->assertStatus(502)->assertJsonPath('error.code', 'sign_in_unavailable');
});

it('never writes the token in the log', function (): void {
    ini_set('zend.exception_ignore_args', '0');
    $refused = googleToken(['aud' => 'turnlog']);
    $unlucky = googleToken();

    expect(logWrittenDuring(fn () => signInWithGoogle($refused)->assertUnprocessable()))->toBe('');

    $this->travel(2)->hours();
    $this->keys = fn () => throw new ConnectionException('Timed out');
    $log = logWrittenDuring(fn () => signInWithGoogle($unlucky)->assertStatus(502));

    // PHP writes the first 15 characters of an argument.
    expect($log)->toContain('Could not connect')->not->toContain(substr($unlucky, 0, 10));
});

it('limits the tries from one IP address', function (): void {
    foreach (range(1, 10) as $try) {
        signInWithGoogle('hello')->assertUnprocessable();
    }

    signInWithGoogle(googleToken())->assertTooManyRequests()->assertJsonPath('error.code', 'too_many_requests');
});
