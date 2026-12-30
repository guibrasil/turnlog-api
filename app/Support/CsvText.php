<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Makes text safe for a cell of a CSV file. Anyone can edit Discogs, so a title
 * could hold a formula that a spreadsheet would run.
 */
final class CsvText
{
    private const string LINE_BREAKS_AND_CONTROLS = '/ *[\p{Cc}\p{Zl}\p{Zp}][\p{Cc}\p{Zl}\p{Zp} ]*/u';

    private const string OUTER_SPACES = '/^\p{Z}+|\p{Z}+$/u';

    /**
     * The start of a cell, before a character that starts a formula, also after
     * spaces, invisible characters and quotes. A semicolon starts a cell too,
     * in countries where Excel separates columns with it.
     */
    private const string START_OF_FORMULA = '/(^|;)(?=[\p{Z}\p{C}"]*[=+\-@＝＋－＠])/u';

    /** Puts the text on one line, and an apostrophe before anything that looks like a formula. */
    public static function clean(string $text): string
    {
        return (string) preg_replace(
            [self::LINE_BREAKS_AND_CONTROLS, self::OUTER_SPACES, self::START_OF_FORMULA],
            [' ', '', "$1'"],
            mb_scrub($text),
        );
    }
}
