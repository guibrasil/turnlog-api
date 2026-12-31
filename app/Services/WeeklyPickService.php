<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Collection;
use App\Models\CollectionItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Chooses a record for each week. A choice is saved, so that it is the same on
 * every device, and stays the same when the collection changes.
 *
 * Picks are passed around as the item id of each week, with the week's Monday as key.
 */
class WeeklyPickService
{
    private const int ATTEMPTS_AFTER_DEADLOCK = 3;

    /**
     * Empty when the collection is.
     *
     * @param  non-empty-list<string>  $weeks  Mondays, with the current week first.
     * @return list<array{week_of: string, item: CollectionItem}>
     */
    public function forWeeks(Collection $collection, array $weeks): array
    {
        $picks = $this->saved($collection, $weeks);

        if (! $this->isComplete($picks, count($weeks), $collection->items()->count())) {
            $picks = $this->complete($collection, $weeks);
        }

        return $this->withItems($picks);
    }

    /**
     * @param  list<string>  $weeks
     * @return array<string, int>
     */
    private function saved(Collection $collection, array $weeks): array
    {
        return $collection->weeklyPicks()
            ->whereIn('week_of', $weeks)
            ->orderBy('week_of')
            ->pluck('collection_item_id', 'week_of')
            ->all();
    }

    /**
     * Every week has a pick, and none repeats while another record is available.
     *
     * @param  array<string, int>  $picks
     */
    private function isComplete(array $picks, int $weekCount, int $itemCount): bool
    {
        return $itemCount === 0 || (
            count($picks) === $weekCount
            && count(array_unique($picks)) === min($weekCount, $itemCount)
        );
    }

    /**
     * Chooses for the weeks without a pick, and again for a future week that repeats
     * a record while another is available.
     *
     * Locking the items makes a second request wait, and stops a record from being
     * removed just as it is chosen. It comes first, because reading anything before
     * it would let MySQL hide the picks that a simultaneous request has just saved.
     *
     * @param  list<string>  $weeks
     * @return array<string, int>
     */
    private function complete(Collection $collection, array $weeks): array
    {
        return DB::transaction(function () use ($collection, $weeks): array {
            $itemIds = $collection->items()->lockForUpdate()->pluck('id')->all();

            if ($itemIds === []) {
                return [];
            }

            $history = $collection->weeklyPicks()->pluck('collection_item_id', 'week_of')->all();
            $picks = [];

            foreach ($weeks as $week) {
                $others = Arr::only($history, array_diff($weeks, [$week]));
                $available = array_values(array_diff($itemIds, $others));
                $saved = $history[$week] ?? null;

                if ($saved === null || (in_array($saved, $picks, true) && $available !== [])) {
                    unset($history[$week]);
                    $history[$week] = $this->choose($available ?: $itemIds, $history, $week);
                    $collection->weeklyPicks()->updateOrCreate(
                        ['week_of' => $week],
                        ['collection_item_id' => $history[$week]],
                    );
                }

                $picks[$week] = $history[$week];
            }

            return $picks;
        }, self::ATTEMPTS_AFTER_DEADLOCK);
    }

    /**
     * The record whose nearest pick, before or after, is furthest away. One that was
     * never picked comes first. Any of them, when several are equally far.
     *
     * @param  non-empty-list<int>  $itemIds
     * @param  array<string, int>  $history
     */
    private function choose(array $itemIds, array $history, string $week): int
    {
        $distances = array_fill_keys($itemIds, PHP_INT_MAX);

        foreach ($history as $pickedWeek => $itemId) {
            if (isset($distances[$itemId])) {
                $distance = abs(strtotime($pickedWeek) - strtotime($week));
                $distances[$itemId] = min($distances[$itemId], $distance);
            }
        }

        return Arr::random(array_keys($distances, max($distances), true));
    }

    /**
     * Leaves out a record that was removed in the meantime.
     *
     * @param  array<string, int>  $picks
     * @return list<array{week_of: string, item: CollectionItem}>
     */
    private function withItems(array $picks): array
    {
        $items = CollectionItem::query()->withAlbum()->findMany(array_unique($picks))->keyBy('id');
        $found = array_filter($picks, fn (int $itemId): bool => $items->has($itemId));

        return array_map(
            fn (string $week, int $itemId): array => ['week_of' => $week, 'item' => $items[$itemId]],
            array_keys($found),
            $found,
        );
    }
}
