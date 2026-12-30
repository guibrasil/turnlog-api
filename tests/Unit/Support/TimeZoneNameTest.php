<?php

declare(strict_types=1);

use App\Support\TimeZoneName;

// From TimeZone.knownTimeZoneIdentifiers on Apple's systems, without the names that every server knows.
it('gives the current name of an older one that phones send', function (string $older): void {
    expect(timezone_identifiers_list())->toContain(TimeZoneName::current($older));
})->with([
    'America/Godthab', 'America/Montreal', 'America/Nipigon', 'America/Pangnirtung', 'America/Rainy_River',
    'America/Santa_Isabel', 'America/Shiprock', 'America/Thunder_Bay', 'America/Yellowknife',
    'Antarctica/South_Pole', 'Asia/Calcutta', 'Asia/Choibalsan', 'Asia/Chongqing', 'Asia/Harbin', 'Asia/Kashgar',
    'Asia/Katmandu', 'Asia/Rangoon', 'Australia/Currie', 'Europe/Kiev', 'Europe/Uzhgorod', 'Europe/Zaporozhye',
    'GMT', 'Pacific/Enderbury', 'Pacific/Johnston', 'Pacific/Ponape', 'Pacific/Truk',
]);

it('keeps any other name', function (string $name): void {
    expect(TimeZoneName::current($name))->toBe($name);
})->with(['America/Sao_Paulo', 'UTC', 'Mars/Olympus', '']);
