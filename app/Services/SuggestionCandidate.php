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

    /*
     * Each level is worth more than everything below it together, even with the most
     * luck: 240 - 120 is more than 90 + 17 + 10, and 30 is more than 17 + 10.
     */
    private const int MOOD = 240;

    /** Points by the days since the last play, with the longest first. */
    private const array REST = [90 => 90, 30 => 60, 7 => 30, 0 => 0];

    private const int RECENT_ARTIST = -60;

    private const int RECENT_STYLE = -60;

    private const int WEATHER = 6;

    private const int TIME_OF_DAY = 6;

    private const int SEASON = 2;

    private const int CHRISTMAS = 2;

    private const int DAY_OF_WEEK = 1;

    private ?CarbonImmutable $lastPlayedAt;

    private ?string $moodSound;

    private ?string $weatherSound;

    private ?string $timeSound;

    private ?string $weatherAndTimeSound;

    private ?string $seasonSound;

    private ?string $daySound;

    public bool $isChristmas;

    private bool $isNamedForChristmas;

    /** @param CollectionItem $item With `plays_max_played_at`, and the release it needs. */
    public function __construct(
        public CollectionItem $item,
        private SuggestionMoment $moment,
        SuggestionSounds $sounds,
        private RecentPlays $recent,
        ChristmasRecords $christmas,
    ) {
        $release = $item->release;

        $this->moodSound = $sounds->forMood($release, $moment->mood);
        $this->weatherSound = $sounds->forWeather($release, $moment->weather);
        $this->timeSound = $sounds->forTimeOfDay($release, $moment->timeOfDay());
        $this->weatherAndTimeSound = $sounds->forWeatherAndTime($release, $moment->weather, $moment->timeOfDay());
        $this->seasonSound = $sounds->forSeason($release, $moment->season);
        $this->daySound = $sounds->forDayOfWeek($release, $moment->dayOfWeek());
        $this->isChristmas = $christmas->include($release);
        $this->isNamedForChristmas = $christmas->areNamedBy($release);
        $this->lastPlayedAt = $item->plays_max_played_at === null
            ? null
            : CarbonImmutable::parse($item->plays_max_played_at, 'UTC');
    }

    /** How well the record suits the moment, before luck. */
    public function points(): int
    {
        $release = $this->item->release;

        return array_sum([
            $this->moodSound === null ? 0 : self::MOOD,
            $this->restPoints(),
            $this->recent->haveArtistOf($release) ? self::RECENT_ARTIST : 0,
            $this->recent->shareStyleWith($release) ? self::RECENT_STYLE : 0,
            $this->weatherSound === null ? 0 : self::WEATHER,
            $this->timeSound === null ? 0 : self::TIME_OF_DAY,
            $this->seasonSound === null ? 0 : self::SEASON,
            $this->isChristmas && $this->moment->isDecember() ? self::CHRISTMAS : 0,
            $this->daySound === null ? 0 : self::DAY_OF_WEEK,
        ]);
    }

    public function suitsMood(): bool
    {
        return $this->moodSound !== null;
    }

    /** By the same artist as one of the last few plays, or in the same style. */
    public function isLikeRecentPlays(): bool
    {
        return $this->recent->haveArtistOf($this->item->release) || $this->recent->shareStyleWith($this->item->release);
    }

    public function hasPlays(): bool
    {
        return $this->lastPlayedAt !== null;
    }

    /** Has no plays, or none for so long that another day makes no difference. */
    public function hasRested(): bool
    {
        return $this->daysSincePlayed() >= array_key_first(self::REST);
    }

    /** A record without plays has rested the longest. */
    private function restPoints(): int
    {
        foreach (self::REST as $days => $points) {
            if ($this->daysSincePlayed() >= $days) {
                return $points;
            }
        }

        return 0;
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
            $this->isNamedForChristmas && $this->moment->isDecember() ? ['code' => SuggestionReason::Christmas] : null,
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
