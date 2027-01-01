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

    private ?string $moodSound;

    private ?string $weatherSound;

    private ?string $timeSound;

    private ?string $weatherAndTimeSound;

    private ?string $seasonSound;

    private ?string $daySound;

    /** @param CollectionItem $item With `plays_max_played_at`, and the release it needs. */
    public function __construct(
        public CollectionItem $item,
        private SuggestionMoment $moment,
        SuggestionSounds $sounds,
    ) {
        $release = $item->release;

        $this->moodSound = $sounds->forMood($release, $moment->mood);
        $this->weatherSound = $sounds->forWeather($release, $moment->weather);
        $this->timeSound = $sounds->forTimeOfDay($release, $moment->timeOfDay());
        $this->weatherAndTimeSound = $sounds->forWeatherAndTime($release, $moment->weather, $moment->timeOfDay());
        $this->seasonSound = $sounds->forSeason($release, $moment->season);
        $this->daySound = $sounds->forDayOfWeek($release, $moment->dayOfWeek());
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
            $this->soundReason(SuggestionReason::Mood, $this->moodSound, ['mood' => $this->moment->mood]),
            $this->playReason(),
            ...$this->weatherAndTimeReasons(),
            $this->soundReason(SuggestionReason::Season, $this->seasonSound, ['season' => $this->moment->season]),
            $this->soundReason(SuggestionReason::DayOfWeek, $this->daySound, ['day' => $this->moment->dayOfWeek()]),
        ]));
    }

    /**
     * @param  array<string, mixed>  $details
     * @return ?array<string, mixed> Null without a sound that suits.
     */
    private function soundReason(SuggestionReason $code, ?string $sound, array $details): ?array
    {
        return $sound === null ? null : ['code' => $code, ...$details, 'sound' => $sound];
    }

    /**
     * One reason when the same style suits both, because "Ambient, good for a rainy
     * evening" would be wrong if Ambient only suited the rain.
     *
     * @return list<?array<string, mixed>>
     */
    private function weatherAndTimeReasons(): array
    {
        $weather = ['weather' => $this->moment->weather];
        $time = ['time_of_day' => $this->moment->timeOfDay()];

        return $this->weatherAndTimeSound !== null
            ? [$this->soundReason(SuggestionReason::WeatherAndTime, $this->weatherAndTimeSound, [...$weather, ...$time])]
            : [
                $this->soundReason(SuggestionReason::Weather, $this->weatherSound, $weather),
                $this->soundReason(SuggestionReason::TimeOfDay, $this->timeSound, $time),
            ];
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
