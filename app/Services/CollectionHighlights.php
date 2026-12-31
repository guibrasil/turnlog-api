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
     * @param  Collection<int, CollectionItem>  $recentlyAdded
     */
    public function __construct(
        public int $collectionCount,
        public int $wishlistCount,
        public array $weeklyPicks,
        public array $memories,
        public Collection $recentlyAdded,
    ) {}
}
