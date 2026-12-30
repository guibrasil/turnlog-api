<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Phones still send the older names of some time zones, and not every server's
 * PHP knows them.
 */
final class TimeZoneName
{
    private const array CURRENT_NAMES = [
        'America/Godthab' => 'America/Nuuk',
        'America/Montreal' => 'America/Toronto',
        'America/Nipigon' => 'America/Toronto',
        'America/Pangnirtung' => 'America/Iqaluit',
        'America/Rainy_River' => 'America/Winnipeg',
        'America/Santa_Isabel' => 'America/Tijuana',
        'America/Shiprock' => 'America/Denver',
        'America/Thunder_Bay' => 'America/Toronto',
        'America/Yellowknife' => 'America/Edmonton',
        'Antarctica/South_Pole' => 'Antarctica/McMurdo',
        'Asia/Calcutta' => 'Asia/Kolkata',
        'Asia/Choibalsan' => 'Asia/Ulaanbaatar',
        'Asia/Chongqing' => 'Asia/Shanghai',
        'Asia/Harbin' => 'Asia/Shanghai',
        'Asia/Kashgar' => 'Asia/Urumqi',
        'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Rangoon' => 'Asia/Yangon',
        'Australia/Currie' => 'Australia/Hobart',
        'Europe/Kiev' => 'Europe/Kyiv',
        'Europe/Uzhgorod' => 'Europe/Kyiv',
        'Europe/Zaporozhye' => 'Europe/Kyiv',
        'GMT' => 'UTC',
        'Pacific/Enderbury' => 'Pacific/Kanton',
        'Pacific/Johnston' => 'Pacific/Honolulu',
        'Pacific/Ponape' => 'Pacific/Pohnpei',
        'Pacific/Truk' => 'Pacific/Chuuk',
    ];

    /** Returns any other name as it came. */
    public static function current(string $name): string
    {
        return self::CURRENT_NAMES[$name] ?? $name;
    }
}
