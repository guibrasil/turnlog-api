<?php

declare(strict_types=1);

use App\Models\CollectionItem;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\OlderDatabase;

/**
 * The old rows as they should be after every migration. Anything else that changes is a fault.
 *
 * @param  array<string, list<array<string, mixed>>>  $rows
 * @return array<string, list<array<string, mixed>>>
 */
function withIntendedChanges(array $rows): array
{
    $rows['users'] = array_map(
        fn (array $user): array => [...$user, 'email' => strtolower($user['email']), 'password' => null],
        $rows['users'],
    );
    $rows['releases'] = array_map(
        fn (array $release): array => [...$release, 'year' => $release['year'] ?: null],
        $rows['releases'],
    );

    return $rows;
}

/**
 * Without the tables and columns that didn't exist then.
 *
 * @param  array<string, list<array<string, mixed>>>  $rows
 * @param  array<string, list<array<string, mixed>>>  $before
 * @return array<string, list<array<string, mixed>>>
 */
function onlyWhatExisted(array $rows, array $before): array
{
    return collect($before)->map(fn (array $old, string $table): array => array_map(
        fn (array $row): array => $old === [] ? $row : array_intersect_key($row, $old[0]),
        $rows[$table],
    ))->all();
}

it('makes every table from nothing, and can undo and repeat it', function (): void {
    Artisan::call('db:wipe', ['--force' => true]);
    OlderDatabase::runTheRest();
    $structure = OlderDatabase::structure();

    Artisan::call('migrate:reset', ['--force' => true]);
    expect(OlderDatabase::structure())->toBe([]);

    OlderDatabase::runTheRest();
    expect(OlderDatabase::structure())->toBe($structure);
});

it('keeps every record of the first version', function (): void {
    OlderDatabase::createBefore(OlderDatabase::newerMigrations()[0]);
    $before = OlderDatabase::rows();

    OlderDatabase::runTheRest();

    expect(onlyWhatExisted(OlderDatabase::rows(), $before))->toBe(withIntendedChanges($before));
});

it('leaves an older database with the same tables as a new one', function (): void {
    OlderDatabase::createBefore(OlderDatabase::newerMigrations()[0]);
    OlderDatabase::runTheRest();
    $updated = OlderDatabase::structure();

    Artisan::call('migrate:fresh', ['--force' => true]);

    expect($updated)->toBe(OlderDatabase::structure());
});

it('changes only what it should', function (string $migration): void {
    OlderDatabase::createBefore($migration);
    $before = OlderDatabase::rows();

    OlderDatabase::run($migration);

    $after = onlyWhatExisted(OlderDatabase::rows(), $before);
    $changed = array_keys(array_filter($before, fn (array $rows, string $table): bool => $rows !== $after[$table], ARRAY_FILTER_USE_BOTH));
    expect($changed)->toBe(match ($migration) {
        '2026_12_27_120001_fill_release_details' => ['releases'],
        '2026_12_27_140002_lowercase_user_emails', '2026_12_27_140003_erase_passwords' => ['users'],
        default => [],
    });
})->with(fn (): array => array_map(
    fn (string $path): string => basename($path, '.php'),
    array_slice(glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [], 9),
));

it('finishes filling the album details after it was stopped halfway', function (): void {
    $migration = '2026_12_27_120001_fill_release_details';
    OlderDatabase::createBefore($migration);
    $updates = 0;
    DB::listen(function (QueryExecuted $query) use (&$updates): void {
        if (str_starts_with(plainSql($query->sql), 'update "releases"') && ++$updates === 3) {
            throw new RuntimeException('The connection was lost.');
        }
    });

    expect(fn () => OlderDatabase::run($migration))->toThrow(RuntimeException::class);
    OlderDatabase::run($migration);

    expect(DB::table('releases')->whereNull('sort_artist')->orWhere('year', 0)->count())->toBe(0);
});

it('never deletes a record saved before moves were recorded', function (): void {
    $migration = '2026_12_29_120000_add_created_by_move_to_collection_items';
    OlderDatabase::createBefore($migration);
    DB::table('collection_items')->update(['wishlisted_at' => '2026-03-04 05:06:07']);
    $count = DB::table('collection_items')->count();

    OlderDatabase::runTheRest();

    expect(DB::table('collection_items')->where('created_by_move', true)->count())->toBe(0);
    $item = CollectionItem::query()->orderBy('id')->firstOrFail();
    $this->actingAs(User::query()->orderBy('id')->firstOrFail())
        ->postJson('/api/v1/wishlist/items', ['collection_item_id' => $item->id])
        ->assertCreated()
        ->assertJsonPath('data.added_at', '2026-03-04T05:06:07Z');
    $this->assertDatabaseCount('collection_items', $count);
});
