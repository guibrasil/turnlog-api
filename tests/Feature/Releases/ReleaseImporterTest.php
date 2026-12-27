<?php

declare(strict_types=1);

use App\Models\Release;
use App\Services\ReleaseImporter;

it('saves the complete details of a Discogs release', function (): void {
    $release = (new ReleaseImporter)->import([
        'id' => 249504,
        'master_id' => 5460,
        'title' => 'London Calling',
        'year' => 1979,
        'country' => 'UK',
        'artists' => [['name' => 'The Clash']],
        'labels' => [['name' => 'CBS', 'catno' => 'CBS CLASH 3']],
        'formats' => [['name' => 'Vinyl', 'descriptions' => ['LP']]],
        'genres' => ['Rock'],
        'styles' => ['Punk'],
    ])->fresh();

    expect($release)
        ->master_id->toBe(5460)
        ->label->toBe('CBS')
        ->catalog_number->toBe('CBS CLASH 3')
        ->country->toBe('UK')
        ->format->toBe('Vinyl, LP')
        ->genres->toBe(['Rock'])
        ->styles->toBe(['Punk'])
        ->sort_artist->toBe('clash')
        ->sort_title->toBe('london calling');
});

it('saves an unknown year as no year', function (): void {
    $release = (new ReleaseImporter)->import(['id' => 1, 'title' => 'Untitled', 'year' => 0]);

    expect($release->fresh()->year)->toBeNull();
});

it('keeps the sort keys in step with the artist and title', function (): void {
    $release = Release::factory()->create(['artist' => 'The Cure', 'title' => 'Faith']);

    $release->update(['artist' => 'A Certain Ratio', 'title' => 'Équateur']);

    expect($release->fresh())
        ->sort_artist->toBe('certain ratio')
        ->sort_title->toBe('equateur');
});
