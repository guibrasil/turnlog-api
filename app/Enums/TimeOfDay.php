<?php

declare(strict_types=1);

namespace App\Enums;

enum TimeOfDay: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Evening = 'evening';
    case Night = 'night';

    /** @param string $time In 24 hours, such as 20:30. */
    public static function at(string $time): self
    {
        return match (true) {
            $time < '05:00' => self::Night,
            $time < '12:00' => self::Morning,
            $time < '17:00' => self::Afternoon,
            $time < '22:00' => self::Evening,
            default => self::Night,
        };
    }
}
