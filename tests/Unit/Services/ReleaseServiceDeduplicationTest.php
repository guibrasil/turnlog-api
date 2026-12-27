<?php

declare(strict_types=1);

use App\Discogs\FakeDiscogsClient;
use App\Services\ReleaseImporter;
use App\Services\ReleaseService;

function fakeResults(array $items): array
{
    return ['results' => $items, 'pagination' => []];
}

it('keeps a single result when all share the same master_id', function (): void {
    $fake = new FakeDiscogsClient;
    $fake->fakeSearch(fakeResults([
        ['id' => 1, 'title' => 'Dookie', 'master_id' => 100],
        ['id' => 2, 'title' => 'Dookie', 'master_id' => 100],
        ['id' => 3, 'title' => 'Dookie', 'master_id' => 100],
    ]));

    $service = new ReleaseService($fake, new ReleaseImporter);
    $results = $service->search('dookie')->releases;

    expect($results)->toHaveCount(1);
    expect($results[0]->discogs_id)->toBe(1);
});

it('keeps one result per distinct master_id', function (): void {
    $fake = new FakeDiscogsClient;
    $fake->fakeSearch(fakeResults([
        ['id' => 1, 'title' => 'Dookie',  'master_id' => 100],
        ['id' => 2, 'title' => 'Dookie',  'master_id' => 100],
        ['id' => 3, 'title' => 'Nimrod',  'master_id' => 200],
        ['id' => 4, 'title' => 'Nimrod',  'master_id' => 200],
    ]));

    $service = new ReleaseService($fake, new ReleaseImporter);
    $results = $service->search('green day')->releases;

    expect($results)->toHaveCount(2);
    expect($results->pluck('discogs_id')->all())->toBe([1, 3]);
});

it('always keeps results that have no master_id', function (): void {
    $fake = new FakeDiscogsClient;
    $fake->fakeSearch(fakeResults([
        ['id' => 1, 'title' => 'Standalone A'],
        ['id' => 2, 'title' => 'Standalone B'],
        ['id' => 3, 'title' => 'Has Master', 'master_id' => 50],
    ]));

    $service = new ReleaseService($fake, new ReleaseImporter);
    $results = $service->search('test')->releases;

    expect($results)->toHaveCount(3);
});

it('returns an empty array when there are no results', function (): void {
    $fake = new FakeDiscogsClient;
    $fake->fakeSearch(['results' => [], 'pagination' => []]);

    $service = new ReleaseService($fake, new ReleaseImporter);

    expect($service->search('nothing')->releases)->toBeEmpty();
});

it('does not merge albums whose master_id is 0', function (): void {
    $fake = new FakeDiscogsClient;
    $fake->fakeSearch(fakeResults([
        ['id' => 1, 'title' => 'Standalone A', 'master_id' => 0],
        ['id' => 2, 'title' => 'Standalone B', 'master_id' => 0],
    ]));

    $results = (new ReleaseService($fake, new ReleaseImporter))->search('test')->releases;

    expect($results->pluck('discogs_id')->all())->toBe([1, 2]);
});
