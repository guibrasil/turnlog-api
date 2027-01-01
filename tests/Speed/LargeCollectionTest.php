<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\Support\LargeCollection;

/*
 * Measures, and isn't part of the ordinary tests: how long it takes depends on the computer.
 *
 *   composer test:mariadb -- tests/Speed
 */

const TIMES_MEASURED = 20;

/** @return array{median: float, slowest: float, memory: float, plan: string} Times in ms and memory in MB. */
function measured(Closure $request): array
{
    // The first one also loads classes and fills the database's memory.
    $queries = [];
    $isListening = true;
    DB::listen(function (QueryExecuted $query) use (&$queries, &$isListening): void {
        $isListening && $queries[] = $query;
    });
    $request();
    $isListening = false;

    $times = [];
    memory_reset_peak_usage();
    $before = memory_get_usage();
    foreach (range(1, TIMES_MEASURED) as $ignored) {
        $start = hrtime(true);
        $request();
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    $memory = (memory_get_peak_usage() - $before) / 1024 ** 2;
    sort($times);

    return ['median' => $times[intdiv(TIMES_MEASURED, 2)], 'slowest' => end($times), 'memory' => $memory, 'plan' => planOfSlowest($queries)];
}

/** @param list<QueryExecuted> $queries */
function planOfSlowest(array $queries): string
{
    $slowest = collect($queries)->sortByDesc('time')->first();
    $explain = DB::getDriverName() === 'sqlite' ? 'explain query plan' : 'explain';

    return collect(DB::select("{$explain} {$slowest->sql}", $slowest->bindings))
        ->map(fn (object $row): string => $row->detail ?? "{$row->table}: {$row->type}, ".($row->key ?? 'no index').", {$row->rows} rows, {$row->Extra}")
        ->prepend(sprintf('%.0f ms: %s', $slowest->time, mb_strimwidth($slowest->sql, 0, 150, '…')))
        ->implode("\n      ");
}

it('answers quickly with a large collection', function (int $size): void {
    // More than a server may allow, because 20,000 records need it. The memory of each request is shown.
    ini_set('memory_limit', '1G');
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->actingAs(LargeCollection::create($size));
    DB::getDriverName() === 'sqlite' ? DB::statement('analyze') : DB::statement('analyze table releases, collection_items, plays');

    $list = fn (string $query): Closure => fn () => $this->getJson("/api/v1/collection?{$query}")->assertOk();
    $lastPage = intdiv($size, 50);
    $searches = [
        'Search, one word' => $list('q=night'),
        'Search, three words' => $list('q=night+river+golden&sort=artist'),
        'Search, with an accent' => $list('q=%C3%89LECTRIQUE&sort=title'),
        'Search, nothing found' => $list('q=nothinglikethis'),
        'Search, last page' => $list("q=invented&sort=title&page={$lastPage}"),
    ];
    $others = [
        'Sorted by date added' => $list('sort=added_at'),
        'Sorted by artist' => $list('sort=artist'),
        'Sorted by title, last page' => $list("sort=title&page={$lastPage}"),
        'Sorted by year' => $list('sort=year'),
    ];
    $suggestions = ['Suggestions' => fn () => $this->postJson('/api/v1/suggestions', [
        'mood' => 'relax', 'weather' => 'rain', 'season' => 'winter', 'local_date' => '2026-12-30', 'local_time' => '20:30',
    ])->assertOk()->assertJsonCount(5, 'data.suggestions')];

    $results = array_map(measured(...), [...$searches, ...$others, ...$suggestions]);

    fprintf(STDERR, "\n%s, %s records, median and slowest of %d\n", DB::getDriverName(), number_format($size), TIMES_MEASURED);
    foreach ($results as $name => $result) {
        fprintf(STDERR, "  %-28s %6.0f ms %6.0f ms %5.0f MB\n      %s\n", $name, $result['median'], $result['slowest'], $result['memory'], $result['plan']);
    }

    if ($size === 5_000) {
        expect(max(array_column(array_intersect_key($results, $searches), 'median')))->toBeLessThan(200)
            ->and($results['Suggestions']['median'])->toBeLessThan(1_000);
    }
})->with([1_000, 5_000, 20_000]);
