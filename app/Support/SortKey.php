<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Turns a name into plain lower case Latin text, so every database sorts its
 * spaces, digits and letters the same way. Only the order of symbols among
 * themselves can differ. A name that can't be written in Latin letters gives an
 * empty key.
 */
final class SortKey
{
    private const int MAX_LENGTH = 255;

    public static function forArtist(string $artist): string
    {
        return self::normalize((string) preg_replace('/^(the|an|a)\s+(?=\S)/iu', '', trim($artist)));
    }

    public static function forTitle(string $title): string
    {
        return self::normalize($title);
    }

    private static function normalize(string $text): string
    {
        // Databases disagree on whether these four come before or after the letters.
        $plain = str_replace(['{', '|', '}', '~'], '', Str::lower(Str::ascii($text)));

        return substr(trim($plain), 0, self::MAX_LENGTH);
    }
}
