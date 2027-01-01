<?php

declare(strict_types=1);

use App\Models\Release;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Saves a release as it was before the new columns existed. */
function releaseFromBefore(int $discogsId, string $raw, ?int $year = 1979): int
{
    return DB::table('releases')->insertGetId([
        'discogs_id' => $discogsId,
        'title' => 'London Calling',
        'artist' => 'The Clash',
        'year' => $year,
        'raw' => $raw,
        'created_at' => '2026-09-20 10:00:00',
        'updated_at' => '2026-09-20 10:00:00',
    ]);
}

function backfillReleaseDetails(): void
{
    (require database_path('migrations/2026_12_27_120001_fill_release_details.php'))->up();
}

it('fills the new columns of records saved before', function (): void {
    Http::fake();
    $raw = '{"id": 249504, "master_id": 5460, "country": "UK", "labels": [{"name": "CBS", "catno": "CLASH 3"}], '
        .'"formats": [{"name": "Vinyl", "descriptions": ["LP"]}], "genres": ["Rock"], "styles": ["Punk"]}';
    $id = releaseFromBefore(249504, $raw);

    backfillReleaseDetails();

    expect(Release::find($id))
        ->master_id->toBe(5460)
        ->label->toBe('CBS')
        ->catalog_number->toBe('CLASH 3')
        ->country->toBe('UK')
        ->format->toBe('Vinyl, LP')
        ->genres->toBe(['Rock'])
        ->styles->toBe(['Punk'])
        ->sort_artist->toBe('clash')
        ->sort_title->toBe('london calling')
        ->year->toBe(1979);
    expect(DB::table('releases')->find($id))
        ->raw->toBe($raw)
        ->updated_at->toBe('2026-09-20 10:00:00');
    Http::assertNothingSent();
});

it('still makes a record sortable when its raw data is unusable', function (string $raw): void {
    if (! json_validate($raw) && DB::getDriverName() === 'mysql') {
        $this->markTestSkipped('The servers\' database refuses to save this.');
    }

    $id = releaseFromBefore(1, $raw, year: 0);

    backfillReleaseDetails();

    expect(Release::find($id))
        ->sort_artist->toBe('clash')
        ->genres->toBe([])
        ->label->toBeNull()
        ->year->toBeNull();
})->with(['not JSON' => 'oops', 'null' => 'null', 'text' => '"text"', 'empty' => '{}']);

it('gives the same result when it runs again', function (): void {
    releaseFromBefore(1, '{"genres": ["Rock"]}');
    backfillReleaseDetails();
    $before = DB::table('releases')->get()->toArray();

    backfillReleaseDetails();

    expect(DB::table('releases')->get()->toArray())->toEqual($before);
});

it('fills every record when there are several batches', function (): void {
    foreach (range(1, 250) as $discogsId) {
        releaseFromBefore($discogsId, '{}');
    }

    backfillReleaseDetails();

    expect(DB::table('releases')->whereNull('sort_artist')->count())->toBe(0);
});
