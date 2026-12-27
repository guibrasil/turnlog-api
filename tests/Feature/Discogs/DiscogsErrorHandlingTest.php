<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Enums\ErrorCode;
use App\Exceptions\Discogs\DiscogsAuthException;
use App\Exceptions\Discogs\DiscogsException;
use App\Exceptions\Discogs\DiscogsNotFoundException;
use App\Exceptions\Discogs\DiscogsRateLimitException;
use App\Exceptions\Discogs\DiscogsServerException;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// ─── HttpDiscogsClient error mapping ────────────────────────────────────────

describe('HttpDiscogsClient maps HTTP errors to domain exceptions', function (): void {
    it('throws DiscogsAuthException on 401', function (): void {
        Http::fake(['*' => Http::response(null, 401)]);

        $client = app(DiscogsClient::class);

        expect(fn () => $client->searchReleases('test'))
            ->toThrow(DiscogsAuthException::class, 'Discogs authentication failed.');
    });

    it('throws DiscogsNotFoundException on 404', function (): void {
        Http::fake(['*' => Http::response(null, 404)]);

        $client = app(DiscogsClient::class);

        expect(fn () => $client->getRelease(999999))
            ->toThrow(DiscogsNotFoundException::class, 'Release not found on Discogs.');
    });

    it('throws DiscogsRateLimitException on 429 with Retry-After header', function (): void {
        Http::fake(['*' => Http::response(null, 429, ['Retry-After' => '45'])]);

        $client = app(DiscogsClient::class);

        try {
            $client->searchReleases('test');
        } catch (DiscogsRateLimitException $e) {
            expect($e->getMessage())->toBe('Discogs rate limit reached.');
            expect($e->retryAfter())->toBe(45);

            return;
        }

        $this->fail('Expected DiscogsRateLimitException was not thrown.');
    });

    it('uses default retryAfter of 60 when Retry-After header is absent', function (): void {
        Http::fake(['*' => Http::response(null, 429)]);

        $client = app(DiscogsClient::class);

        try {
            $client->searchReleases('test');
        } catch (DiscogsRateLimitException $e) {
            expect($e->retryAfter())->toBe(60);

            return;
        }

        $this->fail('Expected DiscogsRateLimitException was not thrown.');
    });

    it('throws DiscogsServerException on 500', function (): void {
        Http::fake(['*' => Http::response(null, 500)]);

        $client = app(DiscogsClient::class);

        expect(fn () => $client->searchReleases('test'))
            ->toThrow(DiscogsServerException::class, 'Discogs server error.');
    });

    it('throws DiscogsServerException on 503', function (): void {
        Http::fake(['*' => Http::response(null, 503)]);

        $client = app(DiscogsClient::class);

        expect(fn () => $client->getRelease(1))
            ->toThrow(DiscogsServerException::class);
    });

    it('throws base DiscogsException for unexpected 4xx status', function (): void {
        Http::fake(['*' => Http::response(null, 403)]);

        $client = app(DiscogsClient::class);

        expect(fn () => $client->searchReleases('test'))
            ->toThrow(DiscogsException::class, 'Discogs request failed with status 403.');
    });

    it('throws base DiscogsException on connection failure', function (): void {
        Http::fake(['*' => fn () => throw new ConnectionException('Network error')]);

        $client = app(DiscogsClient::class);

        expect(fn () => $client->searchReleases('test'))
            ->toThrow(DiscogsException::class, 'Could not connect to Discogs.');
    });

    it('stops waiting for Discogs after 8 seconds', function (Closure $request): void {
        $timeout = null;

        Http::fake(function (Request $sent, array $options) use (&$timeout): never {
            $timeout = $options['timeout'];

            throw new ConnectionException('Operation timed out');
        });

        expect(fn () => $request(app(DiscogsClient::class)))->toThrow(DiscogsException::class)
            ->and($timeout)->toBe(8);
    })->with([
        'search' => fn (DiscogsClient $client) => $client->searchReleases('test'),
        'barcode' => fn (DiscogsClient $client) => $client->searchByBarcode('074643544726'),
        'details' => fn (DiscogsClient $client) => $client->getRelease(1),
    ]);
});

// ─── Endpoint responses when Discogs errors propagate ───────────────────────

describe('API endpoints hide Discogs errors behind stable codes', function (): void {
    beforeEach(function (): void {
        $this->fake = new FakeDiscogsClient;
        $this->app->instance(DiscogsClient::class, $this->fake);
        $this->actingAs(User::factory()->create(), 'sanctum');
    });

    it('returns discogs_unavailable without the original message', function (DiscogsException $exception): void {
        $this->fake->failWith($exception);

        $response = $this->getJson('/api/v1/releases/search?q=radiohead')
            ->assertStatus(502)
            ->assertExactJson(['error' => [
                'code' => 'discogs_unavailable',
                'message' => ErrorCode::DiscogsUnavailable->message(),
                'fields' => [],
            ]]);

        expect($response->getContent())->not->toContain('RAW DISCOGS TEXT');
    })->with([
        'rejected token' => fn () => new DiscogsAuthException('RAW DISCOGS TEXT'),
        'rate limit' => fn () => new DiscogsRateLimitException('RAW DISCOGS TEXT', 30),
        'server error' => fn () => new DiscogsServerException('RAW DISCOGS TEXT'),
        'anything else' => fn () => new DiscogsException('RAW DISCOGS TEXT'),
    ]);

    it('says when to retry if Discogs is limiting requests', function (): void {
        $this->fake->failWith(new DiscogsRateLimitException('Discogs rate limit reached.', 30));

        $this->getJson('/api/v1/releases/search?q=radiohead')
            ->assertStatus(502)
            ->assertHeader('Retry-After', '30');
    });

    it('returns not_found when Discogs does not have the release', function (): void {
        $this->fake->failWith(new DiscogsNotFoundException('RAW DISCOGS TEXT'));

        $this->getJson('/api/v1/releases/249504')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found')
            ->assertJsonPath('error.message', ErrorCode::NotFound->message());
    });
});
