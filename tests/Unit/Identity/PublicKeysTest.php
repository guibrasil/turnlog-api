<?php

declare(strict_types=1);

use App\Exceptions\Identity\IdentityProviderUnavailableException;
use App\Identity\PublicKeys;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Support\TokenSigner;
use Tests\TestCase;

uses(TestCase::class);

function publicKeys(): PublicKeys
{
    return new PublicKeys('https://accounts.example.com/keys');
}

/** Each argument is the key ids of one answer, or the status of a failure. */
function fakeKeys(array|int ...$answers): void
{
    $sequence = Http::sequence();

    foreach ($answers as $answer) {
        is_int($answer)
            ? $sequence->pushStatus($answer)
            : $sequence->push(['keys' => array_map(TokenSigner::publicKey(...), $answer)]);
    }

    Http::fake(['accounts.example.com/keys' => $sequence]);
}

beforeEach(fn () => Http::preventStrayRequests());

it('keeps the keys for one hour', function (): void {
    fakeKeys(['key-1', 'key-2'], ['key-2']);

    expect(publicKeys()->find('key-1'))->not->toBeNull()
        ->and(publicKeys()->find('key-2'))->not->toBeNull();
    Http::assertSentCount(1);

    $this->travel(61)->minutes();

    expect(publicKeys()->find('key-1'))->toBeNull();
    Http::assertSentCount(2);
});

it('fetches the keys again when a key id is unknown', function (): void {
    fakeKeys(['key-1'], ['key-1', 'key-2']);
    publicKeys()->find('key-1');

    expect(publicKeys()->find('key-2'))->not->toBeNull();
    Http::assertSentCount(2);
});

it('fetches for unknown key ids at most once a minute', function (): void {
    fakeKeys(['key-1'], ['key-1'], ['key-1', 'key-2']);
    publicKeys()->find('key-1');

    expect(publicKeys()->find('false-1'))->toBeNull()
        ->and(publicKeys()->find('false-2'))->toBeNull();
    Http::assertSentCount(2);

    $this->travel(61)->seconds();

    expect(publicKeys()->find('key-2'))->not->toBeNull();
});

it('keeps known keys working when fetching again fails', function (): void {
    fakeKeys(['key-1'], 500);
    publicKeys()->find('key-1');

    expect(fn () => publicKeys()->find('key-2'))->toThrow(IdentityProviderUnavailableException::class)
        ->and(publicKeys()->find('key-1'))->not->toBeNull();
});

it('ignores keys that are not for RS256', function (): void {
    Http::fake(['*' => Http::response(['keys' => [
        ['kid' => 'secret', 'kty' => 'oct', 'alg' => 'HS256', 'k' => 'c2VjcmV0'],
        [...TokenSigner::publicKey('other'), 'alg' => 'RS512'],
        ['kty' => 'RSA'],
        [...TokenSigner::publicKey('list'), 'kid' => ['list']],
        'text',
        TokenSigner::publicKey('key-1'),
    ]])]);

    expect(publicKeys()->find('secret'))->toBeNull()
        ->and(publicKeys()->find('other'))->toBeNull()
        ->and(publicKeys()->find('key-1'))->not->toBeNull();
});

it('says that the provider is unavailable', function (Closure $answer): void {
    Http::fake(['*' => $answer]);

    publicKeys()->find('key-1');
})->with([
    'no connection' => [fn () => throw new ConnectionException('Timed out')],
    'an error' => [fn () => Http::response('', 503)],
    'not JSON' => [fn () => Http::response('<html>')],
    'no keys' => [fn () => Http::response(['keys' => []])],
])->throws(IdentityProviderUnavailableException::class);
