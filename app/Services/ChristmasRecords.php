<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Release;

/**
 * Recognizes Christmas records from what Discogs says, which isn't always complete.
 */
final readonly class ChristmasRecords
{
    /** The Discogs style, which covers other holidays too. */
    private const string HOLIDAY = 'Holiday';

    private const string STAGE_AND_SCREEN = 'Stage & Screen';

    /** Not "Noel" without its accent, which is also a name. */
    private const string CHRISTMAS = '/\b(christmas|xmas|weihnacht(en)?|navidad|natale?|no(ë|e\x{308})l)\b/iu';

    private const string OTHER_HOLIDAY = '/\b(hanukkah|chanukah|halloween|easter|thanksgiving|valentine)\b/iu';

    public function include(Release $release): bool
    {
        return $this->areNamedBy($release) || $this->isForTheHolidays($release);
    }

    /**
     * The title says so. A film can have Christmas in its title without being about
     * it, so a soundtrack also needs the style.
     */
    public function areNamedBy(Release $release): bool
    {
        return preg_match(self::CHRISTMAS, $release->title) === 1
            && ($this->hasHolidayStyle($release) || ! in_array(self::STAGE_AND_SCREEN, $release->genres ?? [], true));
    }

    private function isForTheHolidays(Release $release): bool
    {
        return $this->hasHolidayStyle($release) && preg_match(self::OTHER_HOLIDAY, $release->title) !== 1;
    }

    private function hasHolidayStyle(Release $release): bool
    {
        return in_array(self::HOLIDAY, $release->styles ?? [], true);
    }
}
