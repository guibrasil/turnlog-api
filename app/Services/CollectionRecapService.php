<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Collection;
use App\Models\CollectionItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as ItemList;

/**
 * Sums up what was added to a collection in one month.
 */
class CollectionRecapService
{
    /**
     * @param  CarbonImmutable  $startOfMonth  In the collector's time zone.
     * @return array{month: string, added_count: int, top_genre: ?string}
     */
    public function forMonth(Collection $collection, CarbonImmutable $startOfMonth): array
    {
        $items = $collection->items()
            ->where('created_at', '>=', $startOfMonth->utc())
            ->where('created_at', '<', $startOfMonth->addMonth()->utc())
            ->with('release:id,genres')
            ->get(['id', 'release_id']);

        return [
            'month' => $startOfMonth->format('Y-m'),
            'added_count' => $items->count(),
            'top_genre' => $this->topGenre($items),
        ];
    }

    /**
     * The genre of more than half of the records, because the recap says "Most were".
     * When several are, the most common one, and then the first alphabetically.
     *
     * @param  ItemList<int, CollectionItem>  $items
     */
    private function topGenre(ItemList $items): ?string
    {
        return $items
            ->toBase()
            ->flatMap(fn (CollectionItem $item): array => array_unique($item->release->genres ?? []))
            ->countBy()
            ->filter(fn (int $count): bool => $count * 2 > $items->count())
            ->map(fn (int $count, string $name): array => ['name' => $name, 'count' => $count])
            ->sortBy([['count', 'desc'], ['name', 'asc']])
            ->value('name');
    }
}
