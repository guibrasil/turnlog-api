<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use App\Models\WeeklyPick;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    // A Thursday.
    $this->travelTo('2026-12-31 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->collection = Collection::factory()->create(['user_id' => $this->user->id]);
});

/** @return list<int> The ids of the new records. */
function add_records(Collection $collection, int $count): array
{
    return CollectionItem::factory()->count($count)->create(['collection_id' => $collection->id])->modelKeys();
}

/** @return array<string, int> The id of each week's record. */
function weekly_picks(string $timeZone = 'UTC'): array
{
    $picks = test()->getJson('/api/v1/collection/highlights?'.http_build_query(['time_zone' => $timeZone]))
        ->assertOk()
        ->json('data.weekly_picks');

    return array_column(array_map(fn (array $pick): array => [$pick['week_of'], $pick['item']['id']], $picks), 1, 0);
}

/** @param array<string, int> $picks */
function save_picks(Collection $collection, array $picks): void
{
    foreach ($picks as $week => $itemId) {
        WeeklyPick::create(['collection_id' => $collection->id, 'week_of' => $week, 'collection_item_id' => $itemId]);
    }
}

it('picks four different records, for this week and the next three', function (): void {
    $ids = add_records($this->collection, 10);
    add_records(Collection::factory()->create(), 10);

    $picks = weekly_picks();

    expect(array_keys($picks))->toBe(['2026-12-28', '2027-01-04', '2027-01-11', '2027-01-18'])
        ->and(array_unique($picks))->toHaveCount(4)
        ->and(array_diff($picks, $ids))->toBe([]);
});

it('returns picks with the shape of the collection list', function (): void {
    add_records($this->collection, 1);

    $listed = $this->getJson('/api/v1/collection')->assertOk()->json('data.0');

    $this->getJson('/api/v1/collection/highlights')
        ->assertOk()
        ->assertJsonPath('data.weekly_picks.0', ['week_of' => '2026-12-28', 'item' => $listed]);
});

it('keeps the pick all week, and next week shows what it promised', function (): void {
    add_records($this->collection, 30);
    $picks = weekly_picks();

    $this->travelTo('2027-01-03 23:59:59');
    expect(weekly_picks())->toBe($picks);

    $this->travelTo('2027-01-04 00:00:00');
    expect(array_slice(weekly_picks(), 0, 3))->toBe(array_slice($picks, 1));
});

it('writes nothing when every week has its pick', function (): void {
    add_records($this->collection, 10);
    weekly_picks();
    DB::enableQueryLog();

    weekly_picks();

    expect(array_filter(
        array_column(DB::getQueryLog(), 'query'),
        fn (string $sql): bool => ! str_starts_with($sql, 'select'),
    ))->toBe([]);
});

it('gives two devices in different time zones the same pick for a week', function (): void {
    // Still Sunday in São Paulo, already Monday in Tokyo.
    $this->travelTo('2026-12-28 02:30:00');
    add_records($this->collection, 30);

    $saoPaulo = weekly_picks('America/Sao_Paulo');
    $tokyo = weekly_picks('Asia/Tokyo');

    expect(array_key_first($saoPaulo))->toBe('2026-12-21')
        ->and(array_key_first($tokyo))->toBe('2026-12-28')
        ->and(array_intersect_key($tokyo, $saoPaulo))->toBe(array_intersect_key($saoPaulo, $tokyo));
});

it('repeats no record until all have been picked', function (): void {
    add_records($this->collection, 12);

    $picks = [];
    foreach (range(1, 12) as $ignored) {
        $picks[] = array_values(weekly_picks())[0];
        $this->travel(1)->weeks();
    }

    expect(array_unique($picks))->toHaveCount(12);
});

it('picks the record that has waited longest when all have been picked', function (): void {
    $ids = add_records($this->collection, 5);
    save_picks($this->collection, [
        '2026-11-23' => $ids[3],
        '2026-11-30' => $ids[1],
        '2026-12-07' => $ids[4],
        '2026-12-14' => $ids[0],
        '2026-12-21' => $ids[2],
    ]);

    expect(array_values(weekly_picks()))->toBe([$ids[3], $ids[1], $ids[4], $ids[0]]);
});

it('alternates two records', function (): void {
    add_records($this->collection, 2);

    [$first, $second, $third, $fourth] = array_values(weekly_picks());

    expect($first)->not->toBe($second)
        ->and([$third, $fourth])->toBe([$first, $second]);
});

it('repeats the only record', function (): void {
    [$id] = add_records($this->collection, 1);

    expect(array_values(weekly_picks()))->toBe([$id, $id, $id, $id]);
});

it('returns and saves nothing for an empty collection', function (): void {
    expect(weekly_picks())->toBe([])
        ->and(WeeklyPick::count())->toBe(0);
});

it('replaces only the weeks of a removed record', function (int $week): void {
    add_records($this->collection, 10);
    $before = weekly_picks();
    $removedWeek = array_keys($before)[$week];

    $this->deleteJson("/api/v1/collection/items/{$before[$removedWeek]}")->assertNoContent();
    $after = weekly_picks();

    expect($after)->toHaveCount(4)
        ->and(array_unique($after))->toHaveCount(4)
        ->and($after)->not->toContain($before[$removedWeek])
        ->and(array_diff_key($after, [$removedWeek => 0]))->toBe(array_diff_key($before, [$removedWeek => 0]))
        ->and(weekly_picks())->toBe($after);
})->with(['this week' => 0, 'a future week' => 2]);

it('returns nothing once the last record is removed', function (): void {
    [$id] = add_records($this->collection, 1);
    weekly_picks();

    $this->deleteJson("/api/v1/collection/items/{$id}")->assertNoContent();

    expect(weekly_picks())->toBe([])
        ->and(WeeklyPick::count())->toBe(0);
});

it('changes no pick when records are added to a collection with enough', function (): void {
    add_records($this->collection, 4);
    $picks = weekly_picks();

    add_records($this->collection, 20);

    expect(weekly_picks())->toBe($picks);
});

it('gives repeated future weeks to new records, but keeps this week', function (): void {
    [$first] = add_records($this->collection, 1);
    weekly_picks();

    $new = add_records($this->collection, 1);
    $two = weekly_picks();
    expect(array_values($two)[0])->toBe($first)
        ->and(array_unique($two))->toHaveCount(2);

    $new = [...$new, ...add_records($this->collection, 5)];
    $many = weekly_picks();
    expect(array_values($many)[0])->toBe($first)
        ->and(array_unique($many))->toHaveCount(4)
        ->and(array_diff(array_slice($many, 1), $new))->toBe([])
        ->and(weekly_picks())->toBe($many);
});

it('continues from now after months without a request', function (): void {
    add_records($this->collection, 10);
    weekly_picks();

    $this->travelTo('2027-06-02 12:00:00');

    expect(array_keys(weekly_picks()))->toBe(['2027-05-31', '2027-06-07', '2027-06-14', '2027-06-21'])
        ->and(WeeklyPick::count())->toBe(8);
});

it('never saves two picks for the same week', function (): void {
    [$one, $two] = add_records($this->collection, 2);
    save_picks($this->collection, ['2026-12-28' => $one]);

    expect(fn () => save_picks($this->collection, ['2026-12-28' => $two]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('deletes the picks with the account', function (): void {
    add_records($this->collection, 5);
    weekly_picks();

    $this->deleteJson('/api/v1/profile')->assertSuccessful();

    expect(WeeklyPick::count())->toBe(0);
});
