<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const EXPORT_URL = '/api/v1/collection/export';
const EXPORT_HEADER = 'Artist,Title,Year,Label,"Catalog number",Country,Format,Genres,Styles,"Date added","Discogs ID"';
const BYTE_ORDER_MARK = "\u{FEFF}";

beforeEach(function (): void {
    $this->travelTo('2026-12-27 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** @param array<string, mixed> $release */
function own_record(User $user, array $release = [], ?string $addedAt = null): CollectionItem
{
    return CollectionItem::factory()->create([
        'collection_id' => Collection::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])->id,
        'release_id' => Release::factory()->create($release)->id,
        'created_at' => $addedAt ?? now(),
    ]);
}

/** Records whose Discogs ids count up from 1, which is also their order in the file. */
function own_records(User $user, int $count): void
{
    $collection = Collection::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine']);

    foreach (range(1, $count) as $number) {
        $release = Release::factory()->create(['discogs_id' => $number, 'artist' => 'Same', 'title' => 'Same']);
        $collection->items()->create(['release_id' => $release->id]);
    }
}

/** @return list<array<string, string>> The records of the file, as a spreadsheet would read them. */
function exported_records(TestResponse $response): array
{
    $file = fopen('php://memory', 'w+');
    fwrite($file, substr($response->assertOk()->streamedContent(), strlen(BYTE_ORDER_MARK)));
    rewind($file);

    $header = fgetcsv($file, escape: '');
    $records = [];
    while ($row = fgetcsv($file, escape: '')) {
        $records[] = array_combine($header, $row);
    }

    return $records;
}

function when_releases_are_read(int $time, Closure $action): void
{
    $reads = 0;
    DB::listen(function (QueryExecuted $query) use ($time, $action, &$reads): void {
        if (str_starts_with($query->sql, 'select "id", "artist"') && ++$reads === $time) {
            $action();
        }
    });
}

it('exports the collection as a csv file', function (): void {
    own_record($this->user, [
        'discogs_id' => 249504,
        'artist' => 'The Clash',
        'title' => 'London Calling',
        'year' => 1979,
        'label' => 'CBS',
        'catalog_number' => 'CLASH 3',
        'country' => 'UK',
        'format' => 'Vinyl, LP, Album',
        'genres' => ['Rock', 'Folk, World, & Country'],
        'styles' => ['Punk', 'New Wave'],
    ], '2026-12-20 10:00:00');
    own_record($this->user, [
        'discogs_id' => 1,
        'artist' => 'Björk',
        'title' => 'Début',
        'year' => null,
    ], '2026-12-21 10:00:00');

    $response = $this->getJson(EXPORT_URL)
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('turnlog-collection-2026-12-27.csv');
    $content = $response->streamedContent();

    expect($content)->toBe(BYTE_ORDER_MARK.implode("\r\n", [
        EXPORT_HEADER,
        'Björk,Début,,,,,,,,2026-12-21,1',
        '"The Clash","London Calling",1979,CBS,"CLASH 3",UK,"Vinyl, LP, Album","Rock | Folk, World, & Country","Punk | New Wave",2026-12-20,249504',
        '',
    ]))
        ->and($response->headers->get('Content-Length'))->toBe((string) strlen($content))
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('keeps accents, other alphabets and punctuation', function (string $title): void {
    own_record($this->user, ['title' => $title]);

    expect(exported_records($this->getJson(EXPORT_URL))[0]['Title'])->toBe($title);
})->with(['Ágætis byrjun', 'アルバム', 'Party 🎉', 'One, Two', 'The "Best" Of', 'Back\\"slash\\', "Rock 'n' Roll"]);

it('never writes text that a spreadsheet would run as a formula', function (): void {
    own_record($this->user, [
        'artist' => '=1+1',
        'title' => '+1',
        'label' => '-1',
        'catalog_number' => '@A1',
        'country' => '=2',
        'format' => '=3',
        'genres' => ['=4', 'Rock', '-5'],
        'styles' => ['+6'],
    ]);

    expect(exported_records($this->getJson(EXPORT_URL))[0])->toMatchArray([
        'Artist' => "'=1+1",
        'Title' => "'+1",
        'Label' => "'-1",
        'Catalog number' => "'@A1",
        'Country' => "'=2",
        'Format' => "'=3",
        'Genres' => "'=4 | Rock | '-5",
        'Styles' => "'+6",
    ]);
});

it('leaves the cell empty when a detail is missing', function (?array $list): void {
    own_record($this->user, [
        'year' => null,
        'label' => null,
        'catalog_number' => null,
        'country' => null,
        'format' => null,
        'genres' => $list,
        'styles' => $list,
    ]);

    expect(exported_records($this->getJson(EXPORT_URL))[0])->toMatchArray([
        'Year' => '',
        'Label' => '',
        'Catalog number' => '',
        'Country' => '',
        'Format' => '',
        'Genres' => '',
        'Styles' => '',
    ]);
})->with(['null' => [null], 'no items' => [[]]]);

it('sorts by artist and title like My Collection', function (): void {
    own_record($this->user, ['artist' => '坂本龍一', 'title' => 'Async']);
    own_record($this->user, ['artist' => 'The Beatles', 'title' => 'Revolver']);
    own_record($this->user, ['artist' => 'The Beatles', 'title' => 'Help!']);
    own_record($this->user, ['artist' => 'Air', 'title' => 'Moon Safari']);

    expect(array_column(exported_records($this->getJson(EXPORT_URL)), 'Title'))
        ->toBe(['Moon Safari', 'Help!', 'Revolver', 'Async']);
});

it('exports every record once when there are more than one part', function (): void {
    own_records($this->user, 501);

    expect(array_column(exported_records($this->getJson(EXPORT_URL)), 'Discogs ID'))
        ->toEqual(range(1, 501));
});

it('reads many records with few queries and never the full Discogs reply', function (): void {
    own_records($this->user, 500);
    DB::enableQueryLog();

    $this->getJson(EXPORT_URL)->assertOk();

    $queries = array_column(DB::getQueryLog(), 'query');
    expect(count($queries))->toBeLessThanOrEqual(5)
        ->and(implode("\n", $queries))->not->toContain('"raw"')->not->toContain('"releases".*')
        ->not->toContain('select * from "releases"');
});

it('leaves out a record that is removed before it is read', function (): void {
    own_records($this->user, 502);
    when_releases_are_read(1, fn () => CollectionItem::query()->orderByDesc('id')->firstOrFail()->delete());

    expect(array_column(exported_records($this->getJson(EXPORT_URL)), 'Discogs ID'))
        ->toEqual(range(1, 501));
});

it('returns an error instead of half a file', function (): void {
    own_records($this->user, 501);
    when_releases_are_read(2, fn () => throw new RuntimeException('The database went away.'));

    $this->getJson(EXPORT_URL)
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'server_error');
});

it('returns only the header for an empty collection', function (): void {
    expect($this->getJson(EXPORT_URL)->assertOk()->streamedContent())
        ->toBe(BYTE_ORDER_MARK.EXPORT_HEADER."\r\n");
});

it('leaves out the wishlist and other collectors', function (): void {
    own_record(User::factory()->create());
    WishlistItem::factory()->create([
        'wishlist_id' => Wishlist::factory()->create(['user_id' => $this->user->id])->id,
    ]);
    own_record($this->user, ['title' => 'Mine']);

    expect(array_column(exported_records($this->getJson(EXPORT_URL)), 'Title'))->toBe(['Mine']);
});

it('requires a session', function (): void {
    $this->app['auth']->forgetGuards();

    $this->get(EXPORT_URL, ['Accept' => 'text/csv'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

describe('time zone', function (): void {
    beforeEach(function (): void {
        // 23:30 on the 27th in São Paulo.
        $this->travelTo('2026-12-28 02:30:00');
        own_record($this->user);
    });

    it('uses the date where the collector is', function (string $timeZone, string $date): void {
        $response = $this->getJson(EXPORT_URL.'?'.http_build_query(['time_zone' => $timeZone]))
            ->assertDownload("turnlog-collection-{$date}.csv");

        expect(exported_records($response)[0]['Date added'])->toBe($date);
    })->with([
        'behind UTC' => ['America/Sao_Paulo', '2026-12-27'],
        'ahead of UTC' => ['Asia/Tokyo', '2026-12-28'],
        'an older name' => ['America/Shiprock', '2026-12-27'],
        'another older name' => ['Asia/Calcutta', '2026-12-28'],
        'GMT' => ['GMT', '2026-12-28'],
    ]);

    it('uses UTC without a time zone', function (): void {
        $response = $this->getJson(EXPORT_URL)->assertDownload('turnlog-collection-2026-12-28.csv');

        expect(exported_records($response)[0]['Date added'])->toBe('2026-12-28');
    });

    it('refuses an unknown time zone', function (string $query): void {
        $this->getJson(EXPORT_URL.'?'.$query)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors(['time_zone'], 'error.fields');
    })->with(['time_zone=Mars/Olympus', 'time_zone=GMT-0300', 'time_zone[]=UTC', 'time_zone=']);
});

it('limits how often a collector can export', function (): void {
    foreach (range(1, 5) as $ignored) {
        $this->getJson(EXPORT_URL)->assertOk();
    }

    $this->getJson(EXPORT_URL)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '60')
        ->assertJsonPath('error.code', 'too_many_requests');

    $this->getJson('/api/v1/collection')->assertOk();
    $this->actingAs(User::factory()->create())->getJson(EXPORT_URL)->assertOk();

    $this->travel(61)->seconds();
    $this->actingAs($this->user)->getJson(EXPORT_URL)->assertOk();
});
