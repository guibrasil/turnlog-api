<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a record is suggested. The apps write the text. A published value never changes.
 */
enum SuggestionReason: string
{
    case NoPlaysLogged = 'no_plays_logged';
    case NotPlayedSince = 'not_played_since';
}
