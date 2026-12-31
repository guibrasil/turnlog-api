<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/**
 * Chooses what the reminders and widgets show, so that they always agree.
 */
class CollectionHighlightsService
{
    /** The medium widget has room for four. */
    private const int RECENTLY_ADDED = 4;

    public function __construct(
        private readonly CollectionService $collections,
    ) {}

    public function forUser(User $user): CollectionHighlights
    {
        $collection = $this->collections->collectionOf($user);

        return new CollectionHighlights(
            collectionCount: $collection->items()->count(),
            wishlistCount: $user->wishlistItems()->count(),
            recentlyAdded: $collection->items()
                ->withAlbum()
                ->latest()
                ->latest('id')
                ->limit(self::RECENTLY_ADDED)
                ->get(),
        );
    }
}
