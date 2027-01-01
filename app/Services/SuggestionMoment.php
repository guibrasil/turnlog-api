<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\TimeOfDay;
use App\Enums\Weather;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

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

    public function timeOfDay(): ?TimeOfDay
    {
        return $this->localTime === null ? null : TimeOfDay::at($this->localTime);
    }

    /** By the server's date when the collector's is unknown. */
    public function isDecember(): bool
    {
        return CarbonImmutable::parse($this->localDate ?? 'now')->month === CarbonInterface::DECEMBER;
    }

    /** In English and lowercase, such as sunday. The server's day could be another one. */
    public function dayOfWeek(): ?string
    {
        return $this->localDate === null ? null : strtolower(CarbonImmutable::parse($this->localDate)->englishDayOfWeek);
    }
}
