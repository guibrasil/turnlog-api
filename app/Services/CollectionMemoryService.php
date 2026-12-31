<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Support\CollectorCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection as ItemList;

/**
 * Finds the records added exactly one year before each of the coming days.
 */
class CollectionMemoryService
{
    private const int DAYS = 30;

    private const int ITEMS_A_DAY = 3;

    /**
     * Days without a memory are left out. Someone can add hundreds of records in a
     * day, so only ids and dates are read before choosing the ones to show.
     *
     * @return list<array{date: string, added_count: int, items: ItemList<int, CollectionItem>}>
     */
    public function upcoming(Collection $collection, CollectorCalendar $calendar): array
    {
        $days = $calendar->nextDays(self::DAYS);
        $added = $this->addedAround($collection, $days)
            ->groupBy(fn (CollectionItem $item): string => $calendar->firstAnniversary($item->created_at))
            ->only($days);
        $shownIds = $added->flatMap(fn (ItemList $items): ItemList => $items->take(self::ITEMS_A_DAY)->pluck('id'));
        $shown = CollectionItem::query()->withAlbum()->findMany($shownIds)->keyBy('id');

        return $added
            ->map(fn (ItemList $items, string $date): array => [
                'date' => $date,
                'added_count' => $items->count(),
                'items' => $items->take(self::ITEMS_A_DAY)->map(fn (CollectionItem $item): ?CollectionItem => $shown->get($item->id))->filter(),
            ])
            // Removed since the first read.
            ->filter(fn (array $memory): bool => $memory['items']->isNotEmpty())
            ->values()
            ->all();
    }

    /**
     * Starts and ends two days wider than needed, for time zones and February 29.
     *
     * @param  non-empty-list<string>  $days
     * @return ItemList<int, CollectionItem>
     */
    private function addedAround(Collection $collection, array $days): ItemList
    {
        return $collection->items()
            ->whereBetween('created_at', [
                CarbonImmutable::parse($days[0])->subYearNoOverflow()->subDays(2),
                CarbonImmutable::parse($days[array_key_last($days)])->subYearNoOverflow()->addDays(3),
            ])
            ->oldest()
            ->oldest('id')
            ->get(['id', 'created_at'])
            ->toBase();
    }
}
