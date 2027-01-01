<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A database as the first version of the API left it, with invented records,
 * to check what the newer migrations do to it.
 */
final class OlderDatabase
{
    /** The last migration of the first version. */
    private const string LAST_OF_FIRST_VERSION = '2026_09_17_215834_create_wishlist_items_table';

    private const string DAY = '2026-09-20 10:00:00';

    /** @return list<string> In the order they run. */
    public static function newerMigrations(): array
    {
        return array_values(array_filter(
            self::migrations(),
            fn (string $migration): bool => $migration > self::LAST_OF_FIRST_VERSION,
        ));
    }

    /** Erases everything, and makes the tables and records as they were just before the migration. */
    public static function createBefore(string $migration): void
    {
        Artisan::call('db:wipe', ['--force' => true]);

        foreach (self::migrations() as $earlier) {
            // The records go in where they really did, so that every later migration meets them.
            if ($earlier === self::newerMigrations()[0]) {
                self::addRecords();
            }

            if ($earlier === $migration) {
                return;
            }

            self::run($earlier);
        }
    }

    public static function run(string $migration): void
    {
        Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
    }

    /** As a server does when it is updated. */
    public static function runTheRest(): void
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    /** What production may hold: old capitals, passwords, every kind of letter, and poor Discogs data. */
    private static function addRecords(): void
    {
        $users = collect(['Alex@Example.COM' => 'Alex', 'sam@example.com' => 'Sám 🎧', 'EMPTY@EXAMPLE.COM' => str_repeat('n', 255)])
            ->map(fn (string $name, string $email): int => DB::table('users')->insertGetId([
                'name' => $name, 'email' => $email, 'password' => 'hash', 'created_at' => self::DAY, 'updated_at' => self::DAY,
            ]))->values();

        $releases = collect([
            ['London Calling', 'The Clash', 1979, self::discogsReply()],
            ['Debut', 'Björk', 1993, '{"master_id": 0, "labels": [], "genres": null}'],
            ['アルバム', 'Кино', 0, '{}'],
            ['Party 🎉', '???', null, 'null'],
            [str_repeat('Æ', 255), str_repeat('🎵', 255), 0, '"text"'],
            ['100% "Live" \\ Hits!', 'A', 65535, '[]'],
        ])->map(fn (array $release, int $index): int => DB::table('releases')->insertGetId([
            'discogs_id' => $index + 1,
            'title' => $release[0],
            'artist' => $release[1],
            'year' => $release[2],
            'cover_url' => $index === 0 ? 'https://example.com/'.str_repeat('c', 235) : null,
            'raw' => $release[3],
            'created_at' => self::DAY,
            'updated_at' => self::DAY,
        ]));

        foreach ($users->take(2) as $user) {
            foreach (['collection', 'wishlist'] as $list) {
                $listId = DB::table("{$list}s")->insertGetId(['user_id' => $user, 'created_at' => self::DAY, 'updated_at' => self::DAY]);

                // Three albums are in both lists.
                foreach ($list === 'collection' ? $releases->take(5) : $releases->skip(2) as $release) {
                    DB::table("{$list}_items")->insert([
                        "{$list}_id" => $listId, 'release_id' => $release, 'created_at' => self::DAY, 'updated_at' => self::DAY,
                    ]);
                }
            }

            DB::table('personal_access_tokens')->insert([
                'tokenable_type' => 'App\Models\User', 'tokenable_id' => $user, 'name' => 'iPhone',
                'token' => hash('sha256', (string) $user), 'abilities' => '["*"]', 'created_at' => self::DAY, 'updated_at' => self::DAY,
            ]);
        }
    }

    /** @return array<string, list<array<string, mixed>>> Every row of every table, except the list of migrations. */
    public static function rows(): array
    {
        return collect(self::tables())
            ->mapWithKeys(fn (string $table): array => [
                $table => DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all(),
            ])->all();
    }

    /** @return array<string, mixed> The columns, indexes and links of every table. */
    public static function structure(): array
    {
        return collect(self::tables())->mapWithKeys(fn (string $table): array => [$table => [
            'columns' => Schema::getColumns($table),
            'indexes' => collect(Schema::getIndexes($table))->sortBy('name')->values()->all(),
            'links' => collect(Schema::getForeignKeys($table))->sortBy('name')->values()->all(),
        ]])->all();
    }

    /** @return list<string> */
    private static function tables(): array
    {
        return collect(Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false))
            ->reject('migrations')->sort()->values()->all();
    }

    /** @return list<string> */
    private static function migrations(): array
    {
        return array_map(
            fn (string $path): string => basename($path, '.php'),
            glob(database_path('migrations/*.php')) ?: [],
        );
    }

    /** With a label and a format that are longer than their columns. */
    private static function discogsReply(): string
    {
        return (string) json_encode([
            'master_id' => 5460,
            'country' => 'UK',
            'labels' => [['name' => Str::repeat('CBS ☆ ', 60), 'catno' => 'CLASH 3']],
            'formats' => [['name' => 'Vinyl', 'descriptions' => array_fill(0, 60, 'Reissue')]],
            'genres' => ['Rock'],
            'styles' => ['Punk', 'Ska'],
        ], JSON_THROW_ON_ERROR);
    }
}
