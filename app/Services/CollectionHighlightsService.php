<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\CollectorCalendar;
use DateTimeZone;

/**
 * Chooses what the reminders and widgets show, so that they always agree.
 */
class CollectionHighlightsService
{
    private const int WEEKS = 4;

    /** The medium widget has room for four. */
    private const int RECENTLY_ADDED = 4;

    public function __construct(
        private readonly CollectionService $collections,
        private readonly WeeklyPickService $weeklyPicks,
        private readonly CollectionMemoryService $memories,
        private readonly CollectionRecapService $recaps,
    ) {}

    /** Days, weeks and months are those of the collector's time zone. */
    public function forUser(User $user, DateTimeZone $timeZone): CollectionHighlights
    {
        $calendar = new CollectorCalendar($timeZone);
        $collection = $this->collections->collectionOf($user);

        return new CollectionHighlights(
            collectionCount: $collection->items()->count(),
            wishlistCount: $user->wishlistItems()->count(),
            weeklyPicks: $this->weeklyPicks->forWeeks($collection, $calendar->weeks(self::WEEKS)),
            memories: $this->memories->upcoming($collection, $calendar),
            lastMonth: $this->recaps->forMonth($collection, $calendar->startOfMonth(monthsAgo: 1)),
            thisMonth: $this->recaps->forMonth($collection, $calendar->startOfMonth()),
            recentlyAdded: $collection->items()
                ->withAlbum()
                ->latest()
                ->latest('id')
                ->limit(self::RECENTLY_ADDED)
                ->get(),
        );
    }
}
