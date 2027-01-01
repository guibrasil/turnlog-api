<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\TimeOfDay;
use App\Enums\Weather;
use Carbon\CarbonImmutable;

/**
 * When and how the collector wants to listen. Anything unknown is null, and never
 * guessed. It is used for one answer and isn't saved.
 */
final readonly class SuggestionMoment
{
    public ?TimeOfDay $timeOfDay;

    /** In English and lowercase, such as sunday. The server's day could be another one. */
    public ?string $dayOfWeek;

    /** By the server's date when the collector's is unknown. */
    public bool $isDecember;

    /**
     * @param  ?string  $localDate  2026-12-30
     * @param  ?string  $localTime  20:30
     */
    public function __construct(
        public ?Mood $mood = null,
        public ?Weather $weather = null,
        public ?Season $season = null,
        ?string $localDate = null,
        ?string $localTime = null,
    ) {
        $date = $localDate === null ? null : CarbonImmutable::parse($localDate);

        $this->timeOfDay = $localTime === null ? null : TimeOfDay::at($localTime);
        $this->dayOfWeek = $date === null ? null : strtolower($date->englishDayOfWeek);
        $this->isDecember = ($date ?? now())->month === 12;
    }
}
