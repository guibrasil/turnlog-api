<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Finds the style of a record that suits a moment, from the lists in
 * config/suggestions.php. With several, it is the first one Discogs has.
 */
final readonly class SuggestionSounds
{
    /** @var list<string> */
    private array $moodStyles;

    /** @var list<string> */
    private array $moodGenres;

    /** @var list<string> */
    private array $weatherStyles;

    /** @var list<string> */
    private array $timeStyles;

    /** @var array<int, string> */
    private array $weatherAndTimeStyles;

    /** @var list<string> */
    private array $seasonStyles;

    /** @var list<string> */
    private array $dayStyles;

    public function __construct(SuggestionMoment $moment)
    {
        $mood = $this->listFor('mood', $moment->mood?->value);

        $this->moodStyles = $mood['styles'] ?? [];
        $this->moodGenres = $mood['genres'] ?? [];
        $this->weatherStyles = $this->listFor('weather', $moment->weather?->value);
        $this->timeStyles = $this->listFor('time_of_day', $moment->timeOfDay?->value);
        $this->weatherAndTimeStyles = array_intersect($this->weatherStyles, $this->timeStyles);
        $this->seasonStyles = $this->listFor('season', $moment->season?->value);
        $this->dayStyles = $this->listFor('day_of_week', $moment->dayOfWeek);
    }

    /**
     * The style, or the genre of a record that has no styles.
     *
     * @param  list<string>  $styles
     * @param  list<string>  $genres
     */
    public function forMood(array $styles, array $genres): ?string
    {
        return $styles === [] ? $this->firstIn($this->moodGenres, $genres) : $this->firstIn($this->moodStyles, $styles);
    }

    /** @param list<string> $styles */
    public function forWeather(array $styles): ?string
    {
        return $this->firstIn($this->weatherStyles, $styles);
    }

    /** @param list<string> $styles */
    public function forTimeOfDay(array $styles): ?string
    {
        return $this->firstIn($this->timeStyles, $styles);
    }

    /**
     * One style that suits both.
     *
     * @param  list<string>  $styles
     */
    public function forWeatherAndTime(array $styles): ?string
    {
        return $this->firstIn($this->weatherAndTimeStyles, $styles);
    }

    /** @param list<string> $styles */
    public function forSeason(array $styles): ?string
    {
        return $this->firstIn($this->seasonStyles, $styles);
    }

    /** @param list<string> $styles */
    public function forDayOfWeek(array $styles): ?string
    {
        return $this->firstIn($this->dayStyles, $styles);
    }

    /** @return array<array-key, mixed> Empty when the value is unknown, or nothing in particular suits it. */
    private function listFor(string $name, ?string $value): array
    {
        return $value === null ? [] : config("suggestions.{$name}.{$value}", []);
    }

    /**
     * @param  array<int, string>  $wanted
     * @param  list<string>  $names
     */
    private function firstIn(array $wanted, array $names): ?string
    {
        return array_values(array_intersect($names, $wanted))[0] ?? null;
    }
}
