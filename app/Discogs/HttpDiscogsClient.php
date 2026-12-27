<?php

declare(strict_types=1);

namespace App\Discogs;

use App\Exceptions\Discogs\DiscogsAuthException;
use App\Exceptions\Discogs\DiscogsException;
use App\Exceptions\Discogs\DiscogsNotFoundException;
use App\Exceptions\Discogs\DiscogsRateLimitException;
use App\Exceptions\Discogs\DiscogsServerException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class HttpDiscogsClient implements DiscogsClient
{
    private const string BASE_URL = 'https://api.discogs.com';

    /** The largest page Discogs allows. */
    private const int MOST_RESULTS = 100;

    /** Well under PHP's usual 30-second limit, so the app gets our error and not a crash. */
    private const int SECONDS_TO_WAIT = 8;

    public function __construct(private readonly string $token) {}

    /** @return array<string, mixed> */
    public function searchReleases(string $query, int $page = 1): array
    {
        return $this->get('/database/search', [
            'q' => $query,
            'type' => 'release',
            'format' => 'Vinyl',
            'status' => 'Official',
            'page' => $page,
        ])->pageOfResults();
    }

    /** @return array<string, mixed> */
    public function searchByBarcode(string $barcode): array
    {
        return $this->get('/database/search', [
            'barcode' => $barcode,
            'type' => 'release',
            'format' => 'Vinyl',
            'per_page' => self::MOST_RESULTS,
        ])->results();
    }

    /** @return array<string, mixed> */
    public function getRelease(int $id): array
    {
        return $this->get("/releases/{$id}")->release();
    }

    /** @param array<string, mixed> $params */
    private function get(string $path, array $params = []): DiscogsReply
    {
        try {
            return new DiscogsReply($this->buildClient()->get($path, $params)->json());
        } catch (ConnectionException $e) {
            throw new DiscogsException('Could not connect to Discogs.', previous: $e);
        }
    }

    private function buildClient(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->timeout(self::SECONDS_TO_WAIT)
            ->withHeaders([
                'Authorization' => "Discogs token={$this->token}",
                'User-Agent' => 'TurnLog/1.0 +https://github.com/guibrasil/turnlog-api',
            ])
            ->throw(function (Response $response, RequestException $e): void {
                throw match (true) {
                    $response->status() === 401 => new DiscogsAuthException(
                        'Discogs authentication failed.',
                    ),
                    $response->status() === 404 => new DiscogsNotFoundException(
                        'Release not found on Discogs.',
                    ),
                    $response->status() === 429 => new DiscogsRateLimitException(
                        'Discogs rate limit reached.',
                        (int) ($response->header('Retry-After') ?: 60),
                    ),
                    $response->serverError() => new DiscogsServerException(
                        'Discogs server error.',
                    ),
                    default => new DiscogsException(
                        "Discogs request failed with status {$response->status()}.",
                    ),
                };
            });
    }
}
