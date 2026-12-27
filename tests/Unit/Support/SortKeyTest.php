<?php

declare(strict_types=1);

use App\Support\SortKey;

it('ignores one leading article in an artist name', function (string $artist, string $key): void {
    expect(SortKey::forArtist($artist))->toBe($key);
})->with([
    ['The Cure', 'cure'],
    ['A Tribe Called Quest', 'tribe called quest'],
    ['An Horse', 'horse'],
    ['the xx', 'xx'],
    ['The The', 'the'],
    ['Theatre of Hate', 'theatre of hate'],
    ['A', 'a'],
    ['The ', 'the'],
]);

it('keeps the article in a title', function (): void {
    expect(SortKey::forTitle('The Wall'))->toBe('the wall');
});

it('ignores case and accents and uses Latin letters', function (string $text, string $key): void {
    expect(SortKey::forTitle($text))->toBe($key);
})->with([
    ['Équateur', 'equateur'],
    ['Кино', 'kino'],
    ['2112', '2112'],
    ['!!!', '!!!'],
    ['坂本龍一', ''],
    ['~{Test}|', 'test'],
]);

it('fits its column even when letters expand', function (): void {
    expect(strlen(SortKey::forTitle(str_repeat('Æ', 255))))->toBe(255);
});
