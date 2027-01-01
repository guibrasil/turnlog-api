<?php

declare(strict_types=1);

use App\Models\AppleRevocation;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function appleCollector(string $refreshToken = 'refresh-1', string $appleUserId = 'apple-1'): User
{
    $user = User::factory()->create();
    $user->socialAccounts()->create([
        'provider' => 'apple',
        'provider_user_id' => $appleUserId,
        'refresh_token' => $refreshToken,
    ]);

    return $user;
}

beforeEach(function (): void {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $privateKey);
    config(['services.apple' => [
        'client_id' => 'com.guibrasil.turnlog.qa',
        'team_id' => 'TEAM123456',
        'key_id' => 'KEY1234567',
        'private_key' => base64_encode($privateKey),
    ]]);

    $this->reply = fn () => Http::response();
    Http::preventStrayRequests();
    Http::fake(['appleid.apple.com/auth/revoke' => fn (Request $request) => ($this->reply)($request)]);
});

it('revokes the Apple sign-in of a deleted account', function (): void {
    $this->actingAs(appleCollector())->deleteJson('/api/v1/profile')->assertNoContent();

    [$request] = Http::recorded()->sole();
    expect($request->method())->toBe('POST')
        ->and($request->isForm())->toBeTrue()
        ->and($request->data())->toMatchArray([
            'client_id' => 'com.guibrasil.turnlog.qa',
            'token' => 'refresh-1',
            'token_type_hint' => 'refresh_token',
        ])
        ->and($request['client_secret'])->toStartWith('eyJ');
    $this->assertDatabaseCount('apple_revocations', 0);
});

it('asks Apple nothing for an account without an Apple sign-in', function (): void {
    $user = User::factory()->create();
    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'google-1']);

    $this->actingAs($user)->deleteJson('/api/v1/profile')->assertNoContent();

    Http::assertNothingSent();
    $this->assertDatabaseCount('apple_revocations', 0);
});

it('has nothing left to do when the token no longer works', function (): void {
    $this->reply = fn () => Http::response(['error' => 'invalid_grant'], 400);

    $this->actingAs(appleCollector())->deleteJson('/api/v1/profile')->assertNoContent();

    $this->assertDatabaseCount('apple_revocations', 0);
});

it('deletes the account and keeps the revocation when Apple does not accept it', function (Closure $reply): void {
    $this->reply = $reply;

    $this->actingAs(appleCollector())->deleteJson('/api/v1/profile')->assertNoContent();

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('social_accounts', 0);
    expect(AppleRevocation::sole()->refresh_token)->toBe('refresh-1');
})->with([
    'no connection' => [fn () => throw new ConnectionException('Timed out')],
    'an error at Apple' => [fn () => Http::response('', 503)],
    'our settings are refused' => [fn () => Http::response(['error' => 'invalid_client'], 400)],
]);

it('keeps the revocation when a setting is missing', function (): void {
    config(['services.apple.private_key' => null]);

    $this->actingAs(appleCollector())->deleteJson('/api/v1/profile')->assertNoContent();

    $this->assertDatabaseCount('apple_revocations', 1);
    Http::assertNothingSent();
});

it('keeps nothing that names the collector', function (): void {
    $this->travelTo('2026-12-28 10:00:00');
    $this->reply = fn () => Http::response('', 503);

    $this->actingAs(appleCollector())->deleteJson('/api/v1/profile')->assertNoContent();

    $row = (array) DB::table('apple_revocations')->sole();
    expect(array_keys($row))->toBe(['id', 'apple_user_hash', 'refresh_token', 'created_at'])
        ->and($row['apple_user_hash'])->toHaveLength(64)->not->toBe(hash('sha256', 'apple-1'))
        ->and($row['refresh_token'])->not->toContain('refresh-1')
        ->and($row['created_at'])->toBe('2026-12-28 10:00:00')
        ->and(AppleRevocation::sole()->toArray())->not->toHaveKeys(['refresh_token', 'apple_user_hash']);
});

it('deletes an account whose saved token can no longer be read', function (): void {
    $user = appleCollector();
    DB::table('social_accounts')->update(['refresh_token' => 'saved with another app key']);

    $this->actingAs($user)->deleteJson('/api/v1/profile')->assertNoContent();

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('apple_revocations', 1);
    Http::assertNothingSent();
});

it('never writes the token or the private key in the log', function (Closure $reply, string $logged): void {
    ini_set('zend.exception_ignore_args', '0');
    $this->reply = $reply;
    $user = appleCollector('s3cret-refresh');

    $log = logWrittenDuring(fn () => $this->actingAs($user)->deleteJson('/api/v1/profile')->assertNoContent());

    expect($log)->toContain($logged)
        ->not->toContain('s3cret')
        ->not->toContain('eyJ')
        ->not->toContain('apple-1')
        ->not->toContain(substr((string) config('services.apple.private_key'), 0, 15));
})->with([
    'no connection' => [fn () => throw new ConnectionException('Timed out'), 'Could not connect'],
    'refused' => [fn () => Http::response(['error' => 'invalid_client'], 400), 'invalid_client'],
]);

describe('trying again later', function (): void {
    beforeEach(function (): void {
        $this->wait = fn (string $token): AppleRevocation => AppleRevocation::create([
            'apple_user_hash' => AppleRevocation::hashOf($token),
            'refresh_token' => $token,
        ]);
    });

    it('revokes once Apple is available again', function (): void {
        $this->reply = fn () => Http::response('', 503);
        $this->actingAs(appleCollector())->deleteJson('/api/v1/profile')->assertNoContent();
        $this->artisan('apple:revoke-pending')->expectsOutput('Revoked: 0. Waiting: 1. Given up: 0.')->assertSuccessful();
        $this->assertDatabaseCount('apple_revocations', 1);

        $this->reply = fn () => Http::response();
        $this->artisan('apple:revoke-pending')->expectsOutput('Revoked: 1. Waiting: 0. Given up: 0.')->assertSuccessful();

        $this->assertDatabaseCount('apple_revocations', 0);
        expect(Http::recorded()->last()[0]['token'])->toBe('refresh-1');
    });

    it('goes on after one that fails', function (): void {
        $unreadable = ($this->wait)('unreadable');
        DB::table('apple_revocations')->update(['refresh_token' => 'saved with another app key']);
        [$refused] = array_map($this->wait, ['refused', 'accepted']);
        $this->reply = fn (Request $request) => Http::response('', $request['token'] === 'refused' ? 503 : 200);

        $this->artisan('apple:revoke-pending')->expectsOutput('Revoked: 1. Waiting: 2. Given up: 0.')->assertSuccessful();

        expect(AppleRevocation::pluck('id')->all())->toBe([$unreadable->id, $refused->id]);
    });

    it('gives up after 30 days, and says so in the log', function (): void {
        $this->reply = fn () => Http::response('', 503);
        ($this->wait)('s3cret-old');
        $this->travel(1)->day();
        ($this->wait)('s3cret-newer');
        $this->travel(29)->days();

        $log = logWrittenDuring(fn () => $this->artisan('apple:revoke-pending')
            ->expectsOutput('Revoked: 0. Waiting: 1. Given up: 1.')
            ->assertSuccessful()
            ->run());

        expect(AppleRevocation::sole()->refresh_token)->toBe('s3cret-newer')
            ->and($log)->toContain('Gave up revoking Apple sign-ins after 30 days. {"count":1}')->not->toContain('s3cret');
    });

    it('tries one last time before giving up', function (): void {
        ($this->wait)('old');
        $this->travel(40)->days();

        $this->artisan('apple:revoke-pending')->expectsOutput('Revoked: 1. Waiting: 0. Given up: 0.')->assertSuccessful();
    });

    it('does nothing while another run is busy', function (): void {
        ($this->wait)('waiting');
        $this->reply = function () {
            $this->artisan('apple:revoke-pending')->assertSuccessful()->run();

            return Http::response();
        };

        $this->artisan('apple:revoke-pending')->assertSuccessful()->run();

        Http::assertSentCount(1);
    });

    it('does nothing when none is waiting', function (): void {
        $this->artisan('apple:revoke-pending')->expectsOutput('Revoked: 0. Waiting: 0. Given up: 0.')->assertSuccessful();

        Http::assertNothingSent();
    });
});
