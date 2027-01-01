<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Sent by the apps, which know the hemisphere. It is never worked out from the date.
 */
enum Season: string
{
    case Spring = 'spring';
    case Summer = 'summer';
    case Autumn = 'autumn';
    case Winter = 'winter';
}
