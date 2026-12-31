<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

const HIGHLIGHTS_URL = '/api/v1/collection/highlights';

beforeEach(function (): void {
    // A Thursday.
    $this->travelTo('2026-12-31 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** @param array<string, mixed> $release */
function shelve(User $user, ?string $addedAt = null, array $release = []): CollectionItem
{
    return CollectionItem::factory()->create([
        'collection_id' => Collection::firstOrCreate(['user_id' => $user->id], ['name' => 'Mine'])->id,
        'release_id' => Release::factory()->create($release)->id,
        'created_at' => $addedAt ?? now(),
    ]);
}

/** @return array<string, mixed> */
function highlights(?string $timeZone = null): array
{
    $query = $timeZone === null ? '' : '?'.http_build_query(['time_zone' => $timeZone]);

    return test()->getJson(HIGHLIGHTS_URL.$query)->assertOk()->json('data');
}

it('returns the totals of the collection and the wishlist', function (): void {
    shelve($this->user);
    shelve($this->user);
    shelve(User::factory()->create());
    WishlistItem::factory()->create([
        'wishlist_id' => Wishlist::factory()->create(['user_id' => $this->user->id])->id,
    ]);
    WishlistItem::factory()->create();

    expect(highlights())->toMatchArray(['collection_count' => 2, 'wishlist_count' => 1]);
});

it('returns the four newest records, newest first', function (): void {
    $items = array_map(
        fn (string $addedAt): CollectionItem => shelve($this->user, $addedAt),
        ['2026-12-05 10:00:00', '2026-12-01 10:00:00', '2026-12-03 10:00:00', '2026-12-03 10:00:00', '2026-12-04 10:00:00'],
    );
    shelve(User::factory()->create());

    expect(array_column(highlights()['recently_added'], 'id'))
        ->toBe([$items[0]->id, $items[4]->id, $items[3]->id, $items[2]->id]);
});

it('returns records with the shape of the collection list', function (): void {
    shelve($this->user, release: [
        'master_id' => 7654,
        'label' => 'CBS',
        'catalog_number' => 'CLASH 3',
        'country' => 'UK',
        'format' => 'Vinyl, LP, Album',
        'genres' => ['Rock'],
        'styles' => ['Punk'],
    ]);

    $listed = $this->getJson('/api/v1/collection')->assertOk()->json('data.0');

    expect(highlights()['recently_added'])->toBe([$listed]);
});

it('requires a session', function (): void {
    $this->app['auth']->forgetGuards();

    $this->getJson(HIGHLIGHTS_URL)
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('refuses an unknown time zone', function (string $query): void {
    $this->getJson(HIGHLIGHTS_URL.'?'.$query)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors(['time_zone'], 'error.fields');
})->with(['time_zone=Mars/Olympus', 'time_zone[]=UTC', 'time_zone=']);

it('accepts the older time zone names that phones send', function (): void {
    $this->getJson(HIGHLIGHTS_URL.'?time_zone=Asia/Calcutta')->assertOk();
});

describe('memories', function (): void {
    /** @return array<string, list<int>> The ids of each date. */
    function memories(?string $timeZone = null): array
    {
        return array_map(
            fn (array $memory): array => array_column($memory['items'], 'id'),
            array_column(highlights($timeZone)['memories'], null, 'date'),
        );
    }

    it('returns the records added a year before each of the next 30 days', function (): void {
        $first = shelve($this->user, '2025-12-31 00:00:00');
        $last = shelve($this->user, '2026-01-29 23:59:59');
        $middle = shelve($this->user, '2026-01-10 12:00:00');
        shelve($this->user, '2025-12-30 23:59:59');
        shelve($this->user, '2026-01-30 00:00:00');
        shelve(User::factory()->create(), '2026-01-10 12:00:00');

        expect(memories())->toBe([
            '2026-12-31' => [$first->id],
            '2027-01-10' => [$middle->id],
            '2027-01-29' => [$last->id],
        ]);
    });

    it('leaves out records from this year and from two years ago', function (): void {
        shelve($this->user, '2024-12-31 12:00:00');
        shelve($this->user, '2026-12-31 12:00:00');

        expect(memories())->toBe([]);
    });

    it('returns the first three records of a day, and how many there were', function (): void {
        $late = shelve($this->user, '2026-01-10 18:00:00');
        $early = array_map(fn (): CollectionItem => shelve($this->user, '2026-01-10 09:00:00'), range(1, 2));
        shelve($this->user, '2026-01-10 19:00:00');
        $other = shelve($this->user, '2026-01-11 09:00:00');

        $memories = highlights()['memories'];

        expect(array_column($memories, 'added_count', 'date'))->toBe(['2027-01-10' => 4, '2027-01-11' => 1])
            ->and(array_column($memories[0]['items'], 'id'))->toBe([$early[0]->id, $early[1]->id, $late->id])
            ->and(array_column($memories[1]['items'], 'id'))->toBe([$other->id]);
    });

    it('has the shape of the collection list', function (): void {
        shelve($this->user, '2026-01-10 12:00:00');

        $listed = $this->getJson('/api/v1/collection')->assertOk()->json('data.0');

        expect(highlights()['memories'])->toBe([['date' => '2027-01-10', 'added_count' => 1, 'items' => [$listed]]]);
    });

    it('uses the day where the collector is', function (string $timeZone, string $date): void {
        $item = shelve($this->user, '2026-01-10 02:30:00');

        expect(memories($timeZone))->toBe([$date => [$item->id]]);
    })->with([
        'behind UTC' => ['America/Sao_Paulo', '2027-01-09'],
        'UTC' => ['UTC', '2027-01-10'],
        'ahead of UTC' => ['Asia/Tokyo', '2027-01-10'],
    ]);

    it('finds the first and last day where the collector is', function (): void {
        $this->travelTo('2026-12-31 12:00:00');
        // Midnight in São Paulo is 03:00 in UTC.
        shelve($this->user, '2025-12-31 02:59:59');
        $first = shelve($this->user, '2025-12-31 03:00:00');
        $last = shelve($this->user, '2026-01-30 02:59:59');
        shelve($this->user, '2026-01-30 03:00:00');

        expect(memories('America/Sao_Paulo'))->toBe(['2026-12-31' => [$first->id], '2027-01-29' => [$last->id]]);
    });

    it('shows records from February 29 on February 28', function (string $today): void {
        $this->travelTo($today);
        $before = shelve($this->user, '2028-02-28 12:00:00');
        $leapDay = shelve($this->user, '2028-02-29 12:00:00');

        expect(memories())->toBe(['2029-02-28' => [$before->id, $leapDay->id]]);
    })->with([
        'as the first day' => '2029-02-28 12:00:00',
        'as the last day' => '2029-01-30 12:00:00',
    ]);

    it('has nothing on February 29', function (): void {
        $this->travelTo('2028-02-29 12:00:00');
        shelve($this->user, '2027-02-28 12:00:00');
        $march = shelve($this->user, '2027-03-01 12:00:00');

        expect(memories())->toBe(['2028-03-01' => [$march->id]]);
    });

    it('never returns a removed record', function (): void {
        $item = shelve($this->user, '2026-01-10 12:00:00');
        expect(memories())->not->toBe([]);

        $this->deleteJson("/api/v1/collection/items/{$item->id}")->assertNoContent();

        expect(memories())->toBe([]);
    });
});

describe('recaps', function (): void {
    /** @param list<list<string>|null> $genresOfEach */
    function shelve_genres(User $user, array $genresOfEach): void
    {
        foreach ($genresOfEach as $genres) {
            shelve($user, release: ['genres' => $genres]);
        }
    }

    it('counts what was added this month and last month', function (): void {
        shelve($this->user, '2026-12-01 00:00:00', ['genres' => ['Jazz']]);
        shelve($this->user, '2026-12-31 11:00:00', ['genres' => ['Jazz']]);
        shelve($this->user, '2026-11-01 00:00:00', ['genres' => ['Rock']]);
        shelve($this->user, '2026-11-15 12:00:00', ['genres' => ['Rock']]);
        shelve($this->user, '2026-11-30 23:59:59', ['genres' => ['Rock']]);
        shelve($this->user, '2026-10-31 23:59:59');
        shelve(User::factory()->create(), '2026-11-15 12:00:00');

        expect(highlights())->toMatchArray([
            'last_month' => ['month' => '2026-11', 'added_count' => 3, 'top_genre' => 'Rock'],
            'this_month' => ['month' => '2026-12', 'added_count' => 2, 'top_genre' => 'Jazz'],
        ]);
    });

    it('uses the month where the collector is', function (string $timeZone, array $lastMonth, array $thisMonth): void {
        $this->travelTo('2027-01-01 02:30:00');
        shelve($this->user, '2026-12-01 02:30:00');
        shelve($this->user, '2027-01-01 02:15:00');

        $highlights = highlights($timeZone);

        expect(array_values($highlights['last_month']))->toBe([...$lastMonth, null])
            ->and(array_values($highlights['this_month']))->toBe([...$thisMonth, null]);
    })->with([
        'behind UTC' => ['America/Sao_Paulo', ['2026-11', 1], ['2026-12', 1]],
        'UTC' => ['UTC', ['2026-12', 1], ['2027-01', 1]],
        'ahead of UTC' => ['Asia/Tokyo', ['2026-12', 1], ['2027-01', 1]],
    ]);

    it('names a genre only when more than half of the records have it', function (array $genresOfEach, ?string $genre): void {
        shelve_genres($this->user, $genresOfEach);

        expect(highlights()['this_month']['top_genre'])->toBe($genre);
    })->with([
        'more than half' => [[['Rock'], ['Rock', 'Jazz'], ['Pop']], 'Rock'],
        'exactly half' => [[['Rock'], ['Jazz']], null],
        'the more common of two' => [[['Jazz', 'Rock'], ['Jazz', 'Rock'], ['Rock']], 'Rock'],
        'alphabetical when equal' => [[['Rock', 'Jazz'], ['Rock', 'Jazz']], 'Jazz'],
        'repeated in one record' => [[['Rock', 'Rock'], ['Jazz']], null],
        'records without a genre count too' => [[['Rock'], null, []], null],
    ]);

    it('no longer counts a removed record', function (): void {
        $item = shelve($this->user, '2026-11-15 12:00:00');

        $this->deleteJson("/api/v1/collection/items/{$item->id}")->assertNoContent();

        expect(highlights()['last_month']['added_count'])->toBe(0);
    });
});

it('returns zeros and empty lists for an empty collection', function (): void {
    $this->getJson(HIGHLIGHTS_URL)->assertOk()->assertExactJson(['data' => [
        'collection_count' => 0,
        'wishlist_count' => 0,
        'weekly_picks' => [],
        'memories' => [],
        'last_month' => ['month' => '2026-11', 'added_count' => 0, 'top_genre' => null],
        'this_month' => ['month' => '2026-12', 'added_count' => 0, 'top_genre' => null],
        'recently_added' => [],
    ]]);
});

it('needs the same number of queries for any size, and never reads the full Discogs reply', function (): void {
    $queries = function (): array {
        // Choosing the weekly picks takes a few more, once a week.
        highlights();
        DB::flushQueryLog();
        DB::enableQueryLog();
        highlights();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    };
    shelve($this->user, '2026-01-10 12:00:00');
    shelve($this->user, '2026-11-15 12:00:00');
    shelve($this->user);
    $small = $queries();

    foreach (range(1, 100) as $number) {
        shelve($this->user, '2026-01-10 12:00:00');
        shelve($this->user, now()->subDays($number % 60)->toDateTimeString());
    }
    $large = $queries();

    expect(count($large))->toBe(count($small))->toBeLessThanOrEqual(16)
        ->and(implode("\n", $large))->not->toContain('"raw"')->not->toContain('select * from "releases"');
});
