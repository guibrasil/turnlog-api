<?php

declare(strict_types=1);

use App\Discogs\DiscogsRelease;

it('reads the details of a complete release', function (): void {
    $release = new DiscogsRelease([
        'id' => 249504,
        'master_id' => 5460,
        'year' => 1979,
        'country' => 'UK',
        'labels' => [['name' => 'CBS', 'catno' => 'CBS CLASH 3'], ['name' => 'Other', 'catno' => 'X']],
        'formats' => [['name' => 'Vinyl', 'qty' => '2', 'descriptions' => ['LP', 'Album']], ['name' => 'CD']],
        'genres' => ['Rock'],
        'styles' => ['Punk', 'New Wave'],
    ]);

    expect($release->year())->toBe(1979)
        ->and($release->details())->toBe([
            'master_id' => 5460,
            'label' => 'CBS',
            'catalog_number' => 'CBS CLASH 3',
            'country' => 'UK',
            'format' => 'Vinyl, LP, Album',
            'genres' => ['Rock'],
            'styles' => ['Punk', 'New Wave'],
        ]);
});

it('leaves out whatever is missing or malformed', function (array $raw): void {
    $release = new DiscogsRelease($raw);

    expect($release->year())->toBeNull()
        ->and($release->details())->toBe([
            'master_id' => null,
            'label' => null,
            'catalog_number' => null,
            'country' => null,
            'format' => null,
            'genres' => [],
            'styles' => [],
        ]);
})->with([
    'nothing' => [[]],
    'nulls' => [['master_id' => null, 'year' => null, 'country' => null, 'labels' => null, 'formats' => null, 'genres' => null, 'styles' => null]],
    'empty values' => [['master_id' => 0, 'year' => 0, 'country' => '', 'labels' => [], 'formats' => [], 'genres' => [], 'styles' => []]],
    'wrong types' => [['master_id' => 'x', 'year' => [], 'country' => [], 'labels' => 'x', 'formats' => ['x'], 'genres' => 'x', 'styles' => [[], null]]],
    'numbers too large to save' => [['master_id' => -4, 'year' => 70000]],
]);

it('shortens text that would not fit its column', function (): void {
    $details = (new DiscogsRelease(['labels' => [['name' => str_repeat('é', 300)]]]))->details();

    expect($details['label'])->toBe(str_repeat('é', 255));
});
