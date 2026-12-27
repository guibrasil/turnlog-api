<?php

declare(strict_types=1);

use App\Discogs\DiscogsRelease;
use App\Support\SortKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fills the new columns of releases saved before they existed. It is separate
 * from the migration that adds them, so it can run again if it stops halfway.
 */
return new class extends Migration
{
    private const int BATCH_SIZE = 100;

    public function up(): void
    {
        DB::table('releases')
            ->select(['id', 'artist', 'title', 'raw'])
            ->chunkById(self::BATCH_SIZE, function (Collection $releases): void {
                $releases->each($this->fill(...));
            });

        // Discogs sends 0 when the year is unknown, and it used to be saved as it came.
        DB::table('releases')->where('year', 0)->update(['year' => null]);
    }

    public function down(): void
    {
        // The columns go away with the migration that adds them.
    }

    private function fill(stdClass $release): void
    {
        $raw = json_decode($release->raw, associative: true);
        $details = (new DiscogsRelease(is_array($raw) ? $raw : []))->details();

        DB::table('releases')->where('id', $release->id)->update([
            ...$details,
            'genres' => json_encode($details['genres'], JSON_THROW_ON_ERROR),
            'styles' => json_encode($details['styles'], JSON_THROW_ON_ERROR),
            'sort_artist' => SortKey::forArtist($release->artist),
            'sort_title' => SortKey::forTitle($release->title),
        ]);
    }
};
