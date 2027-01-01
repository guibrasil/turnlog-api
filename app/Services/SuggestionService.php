<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CollectionItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Random\Randomizer;

/**
 * Suggests what to play from a collection. It saves nothing.
 */
class SuggestionService
{
    private const int COUNT = 5;

    /** Enough to change the order of similar records, and never of very different ones. */
    private const float MOST_LUCK = 10;

    public function __construct(
        private readonly CollectionService $collections,
        private readonly SuggestionSounds $sounds,
        private readonly ChristmasRecords $christmas,
        private readonly Randomizer $randomizer,
    ) {}

    /** @param list<int> $excludedItemIds Unknown ids are ignored. */
    public function suggest(User $user, SuggestionMoment $moment, array $excludedItemIds = []): CollectionSuggestions
    {
        $collection = $this->collections->collectionOf($user);
        $excluded = array_flip($excludedItemIds);
        $recent = RecentPlays::of($collection);

        $candidates = $collection->items()
            ->withAlbum()
            ->withMax('plays', 'played_at')
            ->get()
            ->toBase()
            ->map(fn (CollectionItem $item): SuggestionCandidate => new SuggestionCandidate($item, $moment, $this->sounds, $recent, $this->christmas))
            ->pipe(fn (Collection $all): Collection => $this->inSeason($all, $moment))
            ->reject(fn (SuggestionCandidate $candidate): bool => isset($excluded[$candidate->item->id]))
            ->sortByDesc(fn (SuggestionCandidate $candidate): float => $candidate->points() + $this->randomizer->getFloat(0, self::MOST_LUCK))
            ->values();

        return new CollectionSuggestions(
            suggestions: $candidates->take(self::COUNT)->all(),
            hasMore: $candidates->count() > self::COUNT,
        );
    }

    /**
     * Leaves out Christmas records outside December, unless the collection has nothing
     * else. Excluded records count, so "Show 5 more" never ends with carols in July.
     *
     * @param  Collection<int, SuggestionCandidate>  $all
     * @return Collection<int, SuggestionCandidate>
     */
    private function inSeason(Collection $all, SuggestionMoment $moment): Collection
    {
        if ($moment->isDecember()) {
            return $all;
        }

        $others = $all->reject(fn (SuggestionCandidate $candidate): bool => $candidate->isChristmas);

        return $others->isEmpty() ? $all : $others;
    }
}
