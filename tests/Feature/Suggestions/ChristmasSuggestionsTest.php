<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\Release;
use App\Models\User;
use App\Services\ChristmasRecords;

beforeEach(function (): void {
    $this->travelTo('2026-07-15 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->collection = Collection::factory()->for($this->user)->create();
});

it('knows a Christmas record', function (string $title, array $genres, array $styles, bool $isChristmas): void {
    $release = new Release(['title' => $title, 'genres' => $genres, 'styles' => $styles]);

    expect((new ChristmasRecords)->include($release))->toBe($isChristmas);
})->with([
    'style and title' => ["Elvis' Christmas Album", ['Rock', 'Pop'], ['Rock & Roll', 'Holiday'], true],
    'style only' => ['Songs For The Season', ['Pop'], ['Holiday'], true],
    'style on a soundtrack' => ['A Charlie Brown Christmas', ['Jazz', 'Stage & Screen'], ['Cool Jazz', 'Holiday', 'Soundtrack'], true],
    'title only' => ['Weihnachten Christmas Noel Natale', ['Classical'], [], true],
    'capitals' => ['MERRY XMAS', ['Pop'], [], true],
    'German' => ['Fröhliche Weihnacht', ['Pop'], [], true],
    'Spanish' => ['Feliz Navidad', ['Latin'], [], true],
    'Portuguese' => ['Um Natal Feliz', ['Latin'], [], true],
    'French' => ['Chants De NOËL', ['Pop'], [], true],
    'French, with a separate accent' => ["Chants De Noe\u{308}l", ['Pop'], [], true],
    'another holiday with the style' => ['Hanukkah +', ['Rock'], ['Alternative Rock', 'Holiday'], false],
    'both holidays' => ['Hanukkah And Christmas Songs', ['Pop'], ['Holiday'], true],
    'a film' => ['Merry Christmas Mr. Lawrence', ['Electronic', 'Stage & Screen'], ['Soundtrack'], false],
    'a name' => ['Noel Rosa', ['Latin'], ['Samba'], false],
    'part of a word' => ['Natalia', ['Pop'], [], false],
    'neither' => ['Messiah', ['Classical'], ['Baroque', 'Oratorio'], false],
    'another record called Easter' => ['Easter', ['Rock'], ['Punk'], false],
]);

it('knows a record without genres or styles by its title', function (): void {
    expect((new ChristmasRecords)->include(new Release(['title' => 'Christmas'])))->toBeTrue()
        ->and((new ChristmasRecords)->include(new Release(['title' => 'Summer'])))->toBeFalse();
});

it('suggests Christmas records only in December', function (string $localDate, bool $isSuggested): void {
    $christmas = suggestible($this->collection, ['styles' => ['Holiday']]);
    suggestible($this->collection);

    expect(in_array($christmas->id, suggestedIds(['local_date' => $localDate]), true))->toBe($isSuggested);
})->with([
    ['2026-11-30', false],
    ['2026-12-01', true],
    ['2026-12-31', true],
    ['2027-01-01', false],
]);

it('uses the date of the server when none is sent', function (string $now, int $count): void {
    $this->travelTo($now);
    suggestible($this->collection, ['styles' => ['Holiday']]);
    suggestible($this->collection);

    expect(suggestedIds())->toHaveCount($count);
})->with([['2026-11-30 23:59:59', 1], ['2026-12-01 00:00:00', 2]]);

it('trusts the local date over the one of the server', function (): void {
    $this->travelTo('2026-12-01 02:00:00');
    suggestible($this->collection, ['styles' => ['Holiday']]);
    $other = suggestible($this->collection);

    expect(suggestedIds(['local_date' => '2026-11-30']))->toBe([$other->id]);
});

it('suggests them in July when the collection has nothing else, without saying that it is Christmas', function (): void {
    $item = suggestible($this->collection, ['title' => 'Christmas Songs', 'styles' => ['Holiday']]);

    expect(array_column(reasonsFor($item), 'code'))->toBe(['no_plays_logged']);
});

it('does not suggest them in July because the other records are excluded', function (): void {
    suggestible($this->collection, ['styles' => ['Holiday']]);
    $other = suggestible($this->collection);

    expect(suggestions(['exclude_item_ids' => [$other->id]]))->toBe(['suggestions' => [], 'has_more' => false]);
});

it('does not count them as more records outside December', function (): void {
    foreach (range(1, 5) as $ignored) {
        suggestible($this->collection);
        suggestible($this->collection, ['styles' => ['Holiday']]);
    }

    expect(suggestions()['has_more'])->toBeFalse()
        ->and(suggestions(['local_date' => '2026-12-24'])['has_more'])->toBeTrue();
});

it('says that it is for Christmas only when the title does', function (string $title, array $codes): void {
    $item = suggestible($this->collection, ['title' => $title, 'styles' => ['Gospel', 'Holiday']]);

    // A Sunday.
    expect(array_column(reasonsFor($item, ['local_date' => '2026-12-20']), 'code'))->toBe($codes);
})->with([
    'named' => ['A Merry Christmas', ['no_plays_logged', 'christmas', 'day_of_week']],
    'not named' => ['The Nutcracker', ['no_plays_logged', 'day_of_week']],
]);

it('does not say so about a film', function (): void {
    $item = suggestible($this->collection, ['title' => 'Merry Christmas Mr. Lawrence', 'genres' => ['Stage & Screen']]);

    expect(array_column(reasonsFor($item, ['local_date' => '2026-12-20']), 'code'))->toBe(['no_plays_logged']);
});
