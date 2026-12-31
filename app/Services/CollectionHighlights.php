<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CollectionItem;
use Illuminate\Support\Collection;

/**
 * What the reminders and widgets show about a collection.
 */
final readonly class CollectionHighlights
{
    /**
     * @param  list<array{week_of: string, item: CollectionItem}>  $weeklyPicks
     * @param  list<array{date: string, added_count: int, items: Collection<int, CollectionItem>}>  $memories
     * @param  array{month: string, added_count: int, top_genre: ?string}  $lastMonth
     * @param  array{month: string, added_count: int, top_genre: ?string}  $thisMonth
     * @param  Collection<int, CollectionItem>  $recentlyAdded
     */
    public function __construct(
        public int $collectionCount,
        public int $wishlistCount,
        public array $weeklyPicks,
        public array $memories,
        public array $lastMonth,
        public array $thisMonth,
        public Collection $recentlyAdded,
    ) {}
}
