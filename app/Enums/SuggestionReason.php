<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a record is suggested. The apps write the text. A published value never changes.
 */
enum SuggestionReason: string
{
    case Mood = 'mood';
    case NoPlaysLogged = 'no_plays_logged';
    case NotPlayedSince = 'not_played_since';
    case WeatherAndTime = 'weather_and_time';
    case Weather = 'weather';
    case TimeOfDay = 'time_of_day';
    case Season = 'season';
    case Christmas = 'christmas';
    case DayOfWeek = 'day_of_week';
}
