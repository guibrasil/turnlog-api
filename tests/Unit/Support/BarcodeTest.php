<?php

declare(strict_types=1);

use App\Support\Barcode;

it('gives every form of the same number', function (string $scanned, array $forms): void {
    expect((new Barcode($scanned))->forms())->toBe($forms);
})->with([
    'UPC' => ['074643544726', ['074643544726', '0074643544726']],
    'the same UPC written as an EAN' => ['0074643544726', ['074643544726', '0074643544726']],
    'EAN' => ['5099748521828', ['5099748521828']],
    'short EAN' => ['50997485', ['50997485']],
    'with spaces' => ['5 099748 521828', ['5099748521828']],
    'with hyphens' => ['0-74643-54472-6', ['074643544726', '0074643544726']],
    'with spaces around it' => [' 5099748521828 ', ['5099748521828']],
]);
