<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Collection;
use App\Models\User;
use App\Support\SortKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Invented records with as much data as Discogs sends, to measure how long requests take.
 */
final class LargeCollection
{
    private const int PLAYS_OF_EACH = 3;

    private const int ROWS_AT_ONCE = 200;

    private const array WORDS = [
        'Night', 'River', 'Golden', 'Blue', 'Machine', 'Summer', 'Électrique', 'Heart', 'City', 'Dreams', 'Über', 'Light',
        'Dance', 'Winter', 'Ocean', 'Señorita', 'Road', 'Silver', 'Garden', 'Mirror', 'Fire', 'Stone', 'Paper', 'Moon',
    ];

    /** Genre and style. */
    private const array SOUNDS = [
        ['Rock', 'Indie Rock'], ['Rock', 'Prog Rock'], ['Jazz', 'Cool Jazz'], ['Jazz', 'Modal'], ['Electronic', 'Ambient'],
        ['Electronic', 'House'], ['Funk / Soul', 'Disco'], ['Funk / Soul', 'Soul'], ['Latin', 'Bossanova'],
        ['Classical', 'Baroque'], ['Folk, World, & Country', 'Folk'], ['Hip Hop', 'Boom Bap'],
    ];

    /** Two collectors have all the records, so a query has to leave out those of the other. */
    public static function create(int $size): User
    {
        // The same numbers every time, so that two measurements compare the same records.
        mt_srand(77);
        $collections = User::factory()->count(2)->create()
            ->map(fn (User $user): int => Collection::factory()->for($user)->create()->id);

        foreach (array_chunk(range(1, $size), self::ROWS_AT_ONCE) as $ids) {
            DB::table('releases')->insert(array_map(self::release(...), $ids));

            foreach ($collections as $index => $collection) {
                $itemIds = array_map(fn (int $id): int => $id + $index * $size, $ids);
                DB::table('collection_items')->insert(array_map(fn (int $itemId, int $releaseId): array => [
                    'id' => $itemId, 'collection_id' => $collection, 'release_id' => $releaseId, 'created_at' => self::someTime(),
                ], $itemIds, $ids));
                DB::table('plays')->insert(collect($itemIds)->crossJoin(range(1, self::PLAYS_OF_EACH))->map(fn (array $play): array => [
                    'collection_item_id' => $play[0], 'idempotency_key' => (string) Str::uuid(), 'played_at' => self::someTime(),
                ])->all());
            }
        }

        return User::firstOrFail();
    }

    /** @return array<string, mixed> */
    private static function release(int $id): array
    {
        $artist = self::words(2).' '.($id % 1500);
        $title = self::words(3).' (Invented)';
        [$genre, $style] = self::SOUNDS[mt_rand(0, count(self::SOUNDS) - 1)];
        $year = mt_rand(1955, 2024);

        return [
            'id' => $id, 'discogs_id' => $id, 'master_id' => $id, 'title' => $title, 'artist' => $artist, 'year' => $year,
            'cover_url' => "https://example.com/covers/{$id}.jpg", 'label' => 'Invented Records', 'catalog_number' => "INV {$id}",
            'country' => 'UK', 'format' => 'Vinyl, LP, Album',
            'genres' => json_encode([$genre]), 'styles' => json_encode([$style]),
            'sort_artist' => SortKey::forArtist($artist), 'sort_title' => SortKey::forTitle($title),
            'raw' => json_encode(self::discogsReply($id, $title, $artist, $year, $genre, $style)),
        ];
    }

    /** @return array<string, mixed> About 8 KB, like an ordinary album. */
    private static function discogsReply(int $id, string $title, string $artist, int $year, string $genre, string $style): array
    {
        return [
            'id' => $id, 'master_id' => $id, 'title' => $title, 'year' => $year, 'artists' => [['name' => $artist]],
            'genres' => [$genre], 'styles' => [$style], 'notes' => Str::repeat('An invented note about this pressing. ', 20),
            'tracklist' => array_map(fn (int $number): array => [
                'position' => ($number > 6 ? 'B' : 'A').$number, 'type_' => 'track', 'title' => self::words(3), 'duration' => '3:45',
                'extraartists' => [['name' => self::words(2), 'role' => 'Written-By', 'resource_url' => "https://example.com/artists/{$number}"]],
            ], range(1, 12)),
            'images' => array_map(fn (int $number): array => [
                'type' => 'secondary', 'uri' => "https://example.com/images/{$id}-{$number}.jpg", 'width' => 600, 'height' => 600,
            ], range(1, 8)),
            'extraartists' => array_map(fn (int $number): array => [
                'name' => self::words(2), 'role' => 'Engineer', 'resource_url' => "https://example.com/artists/{$number}",
            ], range(1, 20)),
        ];
    }

    private static function words(int $count): string
    {
        return implode(' ', array_map(fn (): string => self::WORDS[mt_rand(0, count(self::WORDS) - 1)], range(1, $count)));
    }

    private static function someTime(): string
    {
        return now()->subMinutes(mt_rand(1, 60 * 24 * 1500))->toDateTimeString();
    }
}
