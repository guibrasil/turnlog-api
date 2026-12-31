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
    /** @param Collection<int, CollectionItem> $recentlyAdded */
    public function __construct(
        public int $collectionCount,
        public int $wishlistCount,
        public Collection $recentlyAdded,
    ) {}
}
