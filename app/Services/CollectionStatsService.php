<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Calculates the numbers a collector sees about their collection.
 */
class CollectionStatsService
{
    private const int TOP_GENRES = 5;

    public function forUser(User $user): CollectionStats
    {
        $releases = $this->collectedReleases($user);

        return new CollectionStats(
            collectionCount: $releases->count(),
            wishlistCount: $user->wishlistItems()->count(),
            decades: $this->decades($releases),
            genres: $this->topGenres($releases),
        );
    }

    /**
     * Grouping happens in PHP, because each database reads JSON lists with its own SQL.
     *
     * @return Collection<int, Release>
     */
    private function collectedReleases(User $user): Collection
    {
        return Release::query()
            ->join('collection_items', 'collection_items.release_id', '=', 'releases.id')
            ->join('collections', 'collections.id', '=', 'collection_items.collection_id')
            ->where('collections.user_id', $user->id)
            ->get(['releases.year', 'releases.genres']);
    }

    /**
     * @param  Collection<int, Release>  $releases
     * @return list<array{decade: int, count: int}>
     */
    private function decades(Collection $releases): array
    {
        return $releases
            ->whereNotNull('year')
            ->countBy(fn (Release $release): int => intdiv($release->year, 10) * 10)
            ->sortKeys()
            ->map(fn (int $count, int $decade): array => ['decade' => $decade, 'count' => $count])
            ->values()
            ->all();
    }

    /**
     * Genres with the same count are in alphabetical order, so the list never changes by itself.
     *
     * @param  Collection<int, Release>  $releases
     * @return list<array{name: string, count: int}>
     */
    private function topGenres(Collection $releases): array
    {
        return $releases
            ->toBase()
            ->flatMap(fn (Release $release): array => array_unique($release->genres ?? []))
            ->countBy()
            ->map(fn (int $count, string $name): array => ['name' => $name, 'count' => $count])
            ->sortBy([['count', 'desc'], ['name', 'asc']])
            ->take(self::TOP_GENRES)
            ->values()
            ->all();
    }
}
