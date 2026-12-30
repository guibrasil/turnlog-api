<?php

declare(strict_types=1);

use App\Support\CsvText;

it('marks text that a spreadsheet would run as a formula', function (string $text, string $expected): void {
    expect(CsvText::clean($text))->toBe($expected);
})->with([
    'equals' => ['=1+1', "'=1+1"],
    'plus' => ['+1', "'+1"],
    'minus' => ['-1', "'-1"],
    'at' => ['@SUM(A1)', "'@SUM(A1)"],
    'only the character' => ['=', "'="],
    'full-width equals' => ['＝1', "'＝1"],
    'full-width plus' => ['＋1', "'＋1"],
    'full-width minus' => ['－1', "'－1"],
    'full-width at' => ['＠A1', "'＠A1"],
    'after spaces' => ['  =1', "'=1"],
    'after a tab' => ["\t=1", "'=1"],
    'after a line break' => ["\r\n=1", "'=1"],
    'after a null character' => ["\0=1", "'=1"],
    'after a no-break space' => ["\u{A0}=1", "'=1"],
    'after an ideographic space' => ["\u{3000}=1", "'=1"],
    'after a zero-width space' => ["\u{200B}=1", "'\u{200B}=1"],
    'after a byte order mark' => ["\u{FEFF}=1", "'\u{FEFF}=1"],
    'after an invisible character and a space' => ["\u{200B} =1", "'\u{200B} =1"],
    'after a quote' => ['"=1+1"', "'\"=1+1\""],
    'after a semicolon' => ['Hits;=1+1', "Hits;'=1+1"],
    'after a semicolon and a space' => ['Hits; =1+1', "Hits;' =1+1"],
    'after a semicolon and a quote' => ['Hits;"=1+1"', "Hits;'\"=1+1\""],
    'after every semicolon' => ['=1;-1;Hits;@A1', "'=1;'-1;Hits;'@A1"],
]);

it('does not change ordinary text', function (string $text): void {
    expect(CsvText::clean($text))->toBe($text);
})->with([
    '',
    'Spider-Man',
    'Artist - Title',
    '1+1=2',
    'me@example.com',
    'Hits; Volume 2',
    'Two  spaces',
    '"Heroes"',
    "'Round Midnight",
    '÷',
    'アルバム',
    "\u{1F468}\u{200D}\u{1F469}",
]);

it('writes text on one line', function (string $text): void {
    expect(CsvText::clean($text))->toBe('One Two');
})->with(["One\nTwo", "One\r\nTwo", "One\tTwo", "One \u{2028} Two", " One\0Two\n", "One\u{85}Two"]);

it('repairs invalid characters', function (): void {
    expect(CsvText::clean("Caf\xE9"))->toBe('Caf?')
        ->and(CsvText::clean("\n\xE9\n=1"))->toBe('? =1');
});
