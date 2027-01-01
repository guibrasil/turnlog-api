<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SuggestionReason;
use App\Models\CollectionItem;
use Carbon\CarbonImmutable;

/**
 * A record that could be suggested, and what speaks for it at this moment.
 */
final readonly class SuggestionCandidate
{
    private const int DAYS_UNTIL_WORTH_SAYING = 30;

    private ?CarbonImmutable $lastPlayedAt;

    /** @param CollectionItem $item With `plays_max_played_at`, and the release it needs. */
    public function __construct(public CollectionItem $item)
    {
        $this->lastPlayedAt = $item->plays_max_played_at === null
            ? null
            : CarbonImmutable::parse($item->plays_max_played_at, 'UTC');
    }

    /**
     * Only what is true of this record, with the most important first.
     *
     * @return list<array<string, mixed>>
     */
    public function reasons(): array
    {
        return array_values(array_filter([
            $this->playReason(),
        ]));
    }

    /** @return ?array<string, mixed> */
    private function playReason(): ?array
    {
        return match (true) {
            $this->lastPlayedAt === null => [
                'code' => SuggestionReason::NoPlaysLogged,
                'added_at' => $this->item->created_at,
            ],
            $this->daysSincePlayed() >= self::DAYS_UNTIL_WORTH_SAYING => [
                'code' => SuggestionReason::NotPlayedSince,
                'played_at' => $this->lastPlayedAt,
            ],
            default => null,
        };
    }

    private function daysSincePlayed(): float
    {
        return $this->lastPlayedAt?->diffInDays(now()) ?? INF;
    }
}
