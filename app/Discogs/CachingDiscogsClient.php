<?php

declare(strict_types=1);

namespace App\Discogs;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Shares Discogs replies between all collectors, so nothing personal may be
 * stored here.
 */
final class CachingDiscogsClient implements DiscogsClient
{
    private const int SECONDS_TO_KEEP = 3600;

    public function __construct(private readonly DiscogsClient $inner) {}

    /** @return array<string, mixed> */
    public function searchReleases(string $query, int $page = 1): array
    {
        // Hashed, because a long search would not fit the key column of the cache table.
        $key = 'discogs:search:'.hash('sha256', Str::lower(trim($query))).":{$page}";

        return Cache::remember($key, self::SECONDS_TO_KEEP, fn () => $this->inner->searchReleases($query, $page));
    }

    /** @return array<string, mixed> */
    public function searchByBarcode(string $barcode): array
    {
        $key = "discogs:barcode:{$barcode}";

        return Cache::remember($key, self::SECONDS_TO_KEEP, fn () => $this->inner->searchByBarcode($barcode));
    }

    /** @return array<string, mixed> */
    public function getRelease(int $id): array
    {
        $key = "discogs:release:{$id}";

        return Cache::remember($key, self::SECONDS_TO_KEEP, fn () => $this->inner->getRelease($id));
    }
}
