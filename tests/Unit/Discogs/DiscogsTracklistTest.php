<?php

declare(strict_types=1);

use App\Discogs\DiscogsTracklist;

/** The positions on each side, so that a test can compare them at a glance. */
function positionsBySide(mixed $tracklist): array
{
    return array_map(
        fn (array $side): array => [$side['name'], array_column($side['tracks'], 'position')],
        (new DiscogsTracklist($tracklist))->sides(),
    );
}

function tracksAt(string ...$positions): array
{
    return array_map(fn (string $position): array => [
        'type_' => 'track', 'position' => $position, 'title' => "Track {$position}", 'duration' => '3:19',
    ], $positions);
}

it('groups tracks by side', function (): void {
    expect((new DiscogsTracklist([
        ['type_' => 'track', 'position' => 'A1', 'title' => 'London Calling', 'duration' => '3:19'],
        ['type_' => 'track', 'position' => 'A2', 'title' => 'Brand New Cadillac', 'duration' => ''],
        ['type_' => 'track', 'position' => 'B1', 'title' => 'Hateful', 'duration' => '2:44'],
    ]))->sides())->toBe([
        ['name' => 'A', 'tracks' => [
            ['position' => 'A1', 'title' => 'London Calling', 'duration' => '3:19'],
            ['position' => 'A2', 'title' => 'Brand New Cadillac', 'duration' => null],
        ]],
        ['name' => 'B', 'tracks' => [
            ['position' => 'B1', 'title' => 'Hateful', 'duration' => '2:44'],
        ]],
    ]);
});

it('reads the side from the position', function (array $positions, array $sides): void {
    expect(positionsBySide(tracksAt(...$positions)))->toBe($sides);
})->with([
    'a single with one track a side' => [['A', 'B'], [['A', ['A']], ['B', ['B']]]],
    'a double A side' => [['A', 'AA'], [['A', ['A']], ['AA', ['AA']]]],
    'a double A side with several tracks' => [['A1', 'AA1', 'AA2'], [['A', ['A1']], ['AA', ['AA1', 'AA2']]]],
    'parts of a track' => [['A1a', 'A1b', 'A2.1', 'Ba', 'Bb'], [['A', ['A1a', 'A1b', 'A2.1']], ['B', ['Ba', 'Bb']]]],
    'a separator' => [['A-1', 'A 2'], [['A', ['A-1', 'A 2']]]],
    'a double album' => [['A1', 'B1', 'C1', 'D1'], [['A', ['A1']], ['B', ['B1']], ['C', ['C1']], ['D', ['D1']]]],
    'a side that comes back' => [['A1', 'B1', 'A2'], [['A', ['A1', 'A2']], ['B', ['B1']]]],
]);

it('returns one group without a name when there are no sides', function (array $positions): void {
    expect(positionsBySide(tracksAt(...$positions)))->toBe([[null, $positions]]);
})->with([
    'numbers' => [['1', '2', '3']],
    'no positions' => [['', '']],
    'discs' => [['CD1-1', 'CD1-2', 'DVD-1']],
]);

it('keeps tracks without a side together in one group', function (): void {
    expect(positionsBySide(tracksAt('A1', 'B1', 'CD-1', 'CD-2')))->toBe([
        ['A', ['A1']],
        ['B', ['B1']],
        [null, ['CD-1', 'CD-2']],
    ]);
});

it('leaves out headings', function (): void {
    expect(positionsBySide([
        ['type_' => 'heading', 'position' => '', 'title' => 'Side A', 'duration' => ''],
        ...tracksAt('A1'),
    ]))->toBe([['A', ['A1']]]);
});

it('keeps a track made of parts as one track when it has a position', function (): void {
    expect(positionsBySide([
        ['type_' => 'index', 'position' => 'A1', 'title' => 'Medley', 'sub_tracks' => tracksAt('A1a', 'A1b')],
    ]))->toBe([['A', ['A1']]]);
});

it('lists the parts when only they have positions', function (): void {
    expect(positionsBySide([
        ['type_' => 'index', 'position' => '', 'title' => 'Symphony', 'sub_tracks' => tracksAt('A1', 'A2', 'B1')],
    ]))->toBe([['A', ['A1', 'A2']], ['B', ['B1']]]);
});

it('returns no sides when there are no tracks', function (mixed $tracklist): void {
    expect((new DiscogsTracklist($tracklist))->sides())->toBe([]);
})->with([
    'missing' => [null],
    'empty' => [[]],
    'wrong type' => ['x'],
    'wrong items' => [['x', null, 5]],
]);

it('copes with a track that is missing everything', function (): void {
    expect((new DiscogsTracklist([['title' => ['x'], 'sub_tracks' => 'x']]))->sides())->toBe([
        ['name' => null, 'tracks' => [['position' => '', 'title' => '', 'duration' => null]]],
    ]);
});
