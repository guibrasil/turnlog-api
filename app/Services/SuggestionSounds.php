<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\TimeOfDay;
use App\Enums\Weather;
use App\Models\Release;

/**
 * Finds the style of a record that suits a moment, from the lists in
 * config/suggestions.php. With several, it is the first one Discogs has.
 */
final readonly class SuggestionSounds
{
    /** The style, or the genre of a record that has no styles. */
    public function forMood(Release $release, ?Mood $mood): ?string
    {
        if ($mood === null) {
            return null;
        }

        return ($release->styles ?? []) === []
            ? $this->firstIn(config("suggestions.mood.{$mood->value}.genres"), $release->genres)
            : $this->firstIn(config("suggestions.mood.{$mood->value}.styles"), $release->styles);
    }

    public function forWeather(Release $release, ?Weather $weather): ?string
    {
        return $this->firstIn($this->stylesFor('weather', $weather?->value), $release->styles);
    }

    public function forTimeOfDay(Release $release, ?TimeOfDay $timeOfDay): ?string
    {
        return $this->firstIn($this->stylesFor('time_of_day', $timeOfDay?->value), $release->styles);
    }

    /** One style that suits both. */
    public function forWeatherAndTime(Release $release, ?Weather $weather, ?TimeOfDay $timeOfDay): ?string
    {
        return $this->firstIn(array_intersect(
            $this->stylesFor('weather', $weather?->value),
            $this->stylesFor('time_of_day', $timeOfDay?->value),
        ), $release->styles);
    }

    public function forSeason(Release $release, ?Season $season): ?string
    {
        return $this->firstIn($this->stylesFor('season', $season?->value), $release->styles);
    }

    /** @param ?string $day Such as sunday. */
    public function forDayOfWeek(Release $release, ?string $day): ?string
    {
        return $this->firstIn($this->stylesFor('day_of_week', $day), $release->styles);
    }

    /** @return list<string> Empty when nothing is known, or nothing in particular suits it. */
    private function stylesFor(string $list, ?string $value): array
    {
        return $value === null ? [] : config("suggestions.{$list}.{$value}", []);
    }

    /**
     * @param  array<int, string>  $wanted
     * @param  ?list<string>  $names
     */
    private function firstIn(array $wanted, ?array $names): ?string
    {
        return array_values(array_intersect($names ?? [], $wanted))[0] ?? null;
    }
}
