<?php

declare(strict_types=1);

use App\Enums\ErrorCode;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use App\Identity\IdentityTokenChecker;
use App\Identity\PublicKeys;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Tests\Support\TokenSigner;
use Tests\TestCase;

uses(TestCase::class);

/** @param array<string, mixed> $changes */
function claims(array $changes = []): array
{
    return [
        'iss' => 'https://accounts.example.com',
        'aud' => 'our-app',
        'sub' => 'user-1',
        'iat' => now()->getTimestamp(),
        'exp' => now()->addHour()->getTimestamp(),
        ...$changes,
    ];
}

/** @param array<int, string> $audiences */
function checkToken(string $token, array $audiences = ['our-app', 'our-other-app']): stdClass
{
    return (new IdentityTokenChecker(
        keys: new PublicKeys('https://accounts.example.com/keys'),
        issuers: ['https://accounts.example.com', 'accounts.example.com'],
        audiences: $audiences,
    ))->check($token);
}

function expectRefused(string $token): void
{
    expect(fn () => checkToken($token))->toThrow(function (IdentityException $e): void {
        expect($e->errorCode())->toBe(ErrorCode::IdentityTokenInvalid);
    });
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake(['accounts.example.com/keys' => Http::response(['keys' => [TokenSigner::publicKey()]])]);
});

it('returns the claims of a valid token', function (array $changes): void {
    expect(checkToken(TokenSigner::sign(claims($changes))))->sub->toBe('user-1');
})->with([
    'first audience' => [[]],
    'second audience' => [['aud' => 'our-other-app']],
    'second issuer' => [['iss' => 'accounts.example.com']],
]);

it('refuses a token with a wrong or missing claim', function (array $changes): void {
    expectRefused(TokenSigner::sign(array_filter(claims($changes), fn (mixed $value): bool => $value !== null)));
})->with([
    'another app' => [['aud' => 'their-app']],
    'several apps' => [['aud' => ['our-app', 'their-app']]],
    'no audience' => [['aud' => null]],
    'another issuer' => [['iss' => 'https://evil.example.com']],
    'no issuer' => [['iss' => null]],
    'no user id' => [['sub' => null]],
    'an empty user id' => [['sub' => '']],
    'a user id that is not text' => [['sub' => 123]],
    'a user id too long to save' => [['sub' => str_repeat('1', 256)]],
    'no expiry' => [['exp' => null]],
]);

it('allows 60 seconds for clocks that differ', function (): void {
    $this->freezeSecond();
    $token = TokenSigner::sign(claims());

    $this->travel(3659)->seconds();
    expect(checkToken($token))->sub->toBe('user-1');

    $this->travel(1)->seconds();
    expectRefused($token);
});

it('refuses a token from the future', function (): void {
    expectRefused(TokenSigner::sign(claims(['iat' => now()->addMinutes(5)->getTimestamp()])));
});

it('refuses a token with altered claims', function (): void {
    [$header, , $signature] = explode('.', TokenSigner::sign(claims()));
    $claims = JWT::urlsafeB64Encode(json_encode(claims(['sub' => 'someone-else'])));

    expectRefused("{$header}.{$claims}.{$signature}");
});

it('refuses a token signed with another key', function (): void {
    expectRefused(TokenSigner::sign(claims(), signedBy: 'key-2'));
});

it('refuses other algorithms', function (): void {
    $unsigned = JWT::urlsafeB64Encode('{"alg":"none","kid":"key-1"}').'.'.JWT::urlsafeB64Encode(json_encode(claims())).'.';
    $withPublicKeyAsSecret = JWT::encode(claims(), TokenSigner::publicKey()['n'], 'HS256', 'key-1');

    expectRefused($unsigned);
    expectRefused($withPublicKeyAsSecret);
    expectRefused(TokenSigner::sign(claims(), algorithm: 'RS512'));
});

it('refuses text that is not a token', function (string $token): void {
    expectRefused($token);
})->with([
    'empty' => '',
    'a word' => 'token',
    'dots' => '..',
    'four parts' => 'a.b.c.d',
    'not base64' => '%%%.%%%.%%%',
    'a list as header' => fn (): string => JWT::urlsafeB64Encode('[]').'.e30.c2ln',
    'a number as header' => fn (): string => JWT::urlsafeB64Encode('1').'.e30.c2ln',
    'a key id that is not text' => fn (): string => JWT::urlsafeB64Encode('{"alg":"RS256","kid":["key-1"]}').'.e30.c2ln',
    'no key id' => fn (): string => JWT::urlsafeB64Encode('{"alg":"RS256"}').'.e30.c2ln',
    'broken characters' => fn (): string => JWT::urlsafeB64Encode("{\"alg\":\"RS256\",\"kid\":\"\xff\"}").'.e30.c2ln',
    'claims that are not an object' => fn (): string => JWT::urlsafeB64Encode('{"alg":"RS256","kid":"key-1"}').'.'.JWT::urlsafeB64Encode('"a"').'.c2ln',
]);

it('says that sign-in is unavailable when no audience is set', function (): void {
    checkToken(TokenSigner::sign(claims()), audiences: []);
})->throws(IdentityProviderUnavailableException::class);
