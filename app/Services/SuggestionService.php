<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Support\AlbumSet;
use Illuminate\Support\Collection;

/**
 * Suggests what to play from a collection. It saves nothing.
 */
class SuggestionService
{
    private const int COUNT = 5;

    public function __construct(
        private readonly CollectionService $collections,
        private readonly SuggestionSounds $sounds,
        private readonly ChristmasRecords $christmas,
        private readonly SuggestionPicker $picker,
    ) {}

    /** @param list<int> $excludedItemIds Unknown ids are ignored. */
    public function suggest(User $user, SuggestionMoment $moment, array $excludedItemIds = []): CollectionSuggestions
    {
        $collection = $this->collections->collectionOf($user);
        $recent = RecentPlays::of($collection);
        $excluded = array_flip($excludedItemIds);

        $all = $collection->items()
            ->withAlbum()
            ->withMax('plays', 'played_at')
            ->get()
            ->toBase()
            ->map(fn (CollectionItem $item): SuggestionCandidate => new SuggestionCandidate($item, $moment, $this->sounds, $recent, $this->christmas));

        [$seen, $candidates] = $this->inSeason($all, $moment)
            ->partition(fn (SuggestionCandidate $candidate): bool => isset($excluded[$candidate->item->id]));

        return new CollectionSuggestions(
            suggestions: $candidates->isEmpty() ? [] : $this->picker->pick(
                $candidates,
                self::COUNT,
                new AlbumSet($seen->map(fn (SuggestionCandidate $candidate): Release => $candidate->item->release)),
            ),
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
