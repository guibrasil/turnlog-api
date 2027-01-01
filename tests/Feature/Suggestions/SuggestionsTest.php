<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const SUGGESTIONS_URL = '/api/v1/suggestions';

beforeEach(function (): void {
    // A Wednesday.
    $this->travelTo('2026-12-30 20:30:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->collection = Collection::factory()->for($this->user)->create();
});

it('returns records with the shape of the collection list', function (): void {
    suggestible($this->collection);
    $listed = $this->getJson('/api/v1/collection')->assertOk()->json('data.0');

    $this->postJson(SUGGESTIONS_URL)->assertOk()->assertExactJson(['data' => [
        'suggestions' => [[
            'item' => $listed,
            'reasons' => [['code' => 'no_plays_logged', 'added_at' => '2026-12-30T20:30:00Z']],
        ]],
        'has_more' => false,
    ]]);
});

it('returns an empty list for an empty collection', function (): void {
    $this->postJson(SUGGESTIONS_URL)
        ->assertOk()
        ->assertExactJson(['data' => ['suggestions' => [], 'has_more' => false]]);
});

it('requires a session', function (): void {
    $this->app['auth']->forgetGuards();

    $this->postJson(SUGGESTIONS_URL)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});

it('never suggests the records of another collector', function (): void {
    suggestible(Collection::factory()->create());
    $own = suggestible($this->collection);

    expect(suggestedIds())->toBe([$own->id]);
});

it('never suggests an excluded record', function (): void {
    $items = collect(range(1, 8))->map(fn (): CollectionItem => suggestible($this->collection));
    $excluded = $items->take(4)->pluck('id')->all();

    expect(suggestedIds(['exclude_item_ids' => $excluded]))
        ->toHaveCount(4)
        ->each->not->toBeIn($excluded);
});

it('returns an empty list when every record is excluded', function (): void {
    $item = suggestible($this->collection);

    $this->postJson(SUGGESTIONS_URL, ['exclude_item_ids' => [$item->id]])
        ->assertOk()
        ->assertExactJson(['data' => ['suggestions' => [], 'has_more' => false]]);
});

it('ignores excluded ids that are unknown or belong to someone else', function (): void {
    $own = suggestible($this->collection);
    $other = suggestible(Collection::factory()->create());

    expect(suggestedIds(['exclude_item_ids' => [$other->id, 999_999]]))->toBe([$own->id]);
});

it('says whether there are more than 5', function (int $count, bool $hasMore): void {
    foreach (range(1, $count) as $ignored) {
        suggestible($this->collection);
    }

    $data = suggestions();

    expect($data['suggestions'])->toHaveCount(5)->and($data['has_more'])->toBe($hasMore);
})->with([[5, false], [6, true]]);

it('accepts every field as null', function (): void {
    $this->postJson(SUGGESTIONS_URL, [
        'mood' => null, 'weather' => null, 'season' => null,
        'local_date' => null, 'local_time' => null, 'exclude_item_ids' => null,
    ])->assertOk();
});

it('accepts every mood, weather and season', function (string $field, array $values): void {
    foreach ($values as $value) {
        $this->postJson(SUGGESTIONS_URL, [$field => $value])->assertOk();
    }
})->with([
    ['mood', ['relax', 'focus', 'dance', 'dinner']],
    ['weather', ['clear', 'cloudy', 'rain', 'storm', 'snow']],
    ['season', ['spring', 'summer', 'autumn', 'winter']],
]);

it('refuses a wrong value', function (string $field, mixed $value, ?string $errorField = null): void {
    $this->postJson(SUGGESTIONS_URL, [$field => $value])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => []]])
        ->assertJson(fn ($json) => $json->where('error.fields', fn ($fields): bool => $fields->has($errorField ?? $field))->etc());
})->with([
    'unknown mood' => ['mood', 'relaxed'],
    'mood as a list' => ['mood', ['relax']],
    'unknown weather' => ['weather', 'fog'],
    'unknown season' => ['season', 'fall'],
    'a day that does not exist' => ['local_date', '2026-02-30'],
    'a date with a time' => ['local_date', '2026-12-30T20:30:00Z'],
    'a 12-hour time' => ['local_time', '8:30 PM'],
    'an hour that does not exist' => ['local_time', '24:00'],
    'an id outside a list' => ['exclude_item_ids', 12],
    'ids with names' => ['exclude_item_ids', ['a' => 12]],
    'an id of zero' => ['exclude_item_ids', [0], 'exclude_item_ids.0'],
    'an id that is text' => ['exclude_item_ids', ['x'], 'exclude_item_ids.0'],
    'too many ids' => ['exclude_item_ids', range(1, 1001)],
]);

it('accepts 1,000 excluded ids', function (): void {
    $this->postJson(SUGGESTIONS_URL, ['exclude_item_ids' => range(1, 1000)])->assertOk();
});

it('says when a record was last played, from 30 days ago', function (string $playedAt, array $reasons): void {
    $item = suggestible($this->collection, plays: ['2026-01-01 10:00:00', $playedAt]);

    expect(reasonsFor($item))->toBe($reasons);
})->with([
    'exactly 30 days' => ['2026-11-30 20:30:00', [['code' => 'not_played_since', 'played_at' => '2026-11-30T20:30:00Z']]],
    'a second less' => ['2026-11-30 20:30:01', []],
]);

it('goes back to no plays after an undo', function (): void {
    $item = suggestible($this->collection, plays: ['2026-12-30 10:00:00']);
    expect(reasonsFor($item))->toBe([]);

    $this->deleteJson("/api/v1/collection/items/{$item->id}/plays/{$item->plays()->value('id')}")->assertNoContent();

    expect(array_column(reasonsFor($item), 'code'))->toBe(['no_plays_logged']);
});

it('needs the same number of queries for any size, and never reads the full Discogs reply', function (): void {
    $queries = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        suggestions(['mood' => 'relax']);
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    };
    foreach (range(1, 5) as $ignored) {
        suggestible($this->collection, [], ['2026-12-01 10:00:00']);
    }
    $small = $queries();

    foreach (range(1, 200) as $ignored) {
        suggestible($this->collection, [], ['2026-12-01 10:00:00', '2026-12-02 10:00:00']);
    }
    $large = $queries();

    expect(count($large))->toBe(count($small))->toBeLessThanOrEqual(8)
        ->and(implode("\n", $large))->not->toContain('"raw"')->not->toContain('select * from "releases"');
});

it('saves and logs nothing about the moment', function (): void {
    foreach (range(1, 6) as $ignored) {
        suggestible($this->collection);
    }
    DB::enableQueryLog();

    $log = logWrittenDuring(fn (): array => suggestions([
        'mood' => 'relax', 'weather' => 'rain', 'season' => 'winter', 'local_date' => '2026-12-30', 'local_time' => '20:30',
    ]));

    expect($log)->toBe('')
        ->and(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql): bool => ! str_starts_with($sql, 'select'),
        ))->toBe([]);
});
