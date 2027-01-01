<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What to play next, best first.
 */
final readonly class CollectionSuggestions
{
    /**
     * @param  list<SuggestionCandidate>  $suggestions
     * @param  bool  $hasMore  Whether other records could be suggested after these.
     */
    public function __construct(
        public array $suggestions,
        public bool $hasMore,
    ) {}
}
