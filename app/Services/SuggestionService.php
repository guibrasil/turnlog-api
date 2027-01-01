<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CollectionItem;
use App\Models\User;

/**
 * Suggests what to play from a collection. It saves nothing.
 */
class SuggestionService
{
    private const int COUNT = 5;

    public function __construct(
        private readonly CollectionService $collections,
        private readonly SuggestionSounds $sounds,
    ) {}

    /** @param list<int> $excludedItemIds Unknown ids are ignored. */
    public function suggest(User $user, SuggestionMoment $moment, array $excludedItemIds = []): CollectionSuggestions
    {
        $candidates = $this->collections->collectionOf($user)
            ->items()
            ->withAlbum()
            ->withMax('plays', 'played_at')
            ->get()
            ->except($excludedItemIds)
            ->toBase()
            ->map(fn (CollectionItem $item): SuggestionCandidate => new SuggestionCandidate($item, $moment, $this->sounds))
            ->values();

        return new CollectionSuggestions(
            suggestions: $candidates->take(self::COUNT)->all(),
            hasMore: $candidates->count() > self::COUNT,
        );
    }
}
