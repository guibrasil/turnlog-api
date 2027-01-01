<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\Weather;

/**
 * When and how the collector wants to listen. Anything unknown is null, and never
 * guessed. It is used for one answer and isn't saved.
 */
final readonly class SuggestionMoment
{
    /**
     * @param  ?string  $localDate  2026-12-30
     * @param  ?string  $localTime  20:30
     */
    public function __construct(
        public ?Mood $mood = null,
        public ?Weather $weather = null,
        public ?Season $season = null,
        public ?string $localDate = null,
        public ?string $localTime = null,
    ) {}
}
