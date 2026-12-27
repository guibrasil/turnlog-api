<?php

declare(strict_types=1);

namespace App\Services;

use App\Discogs\DiscogsRelease;
use App\Models\Release;

class ReleaseImporter
{
    /** @param array<string, mixed> $discogsRelease */
    public function import(array $discogsRelease): Release
    {
        $release = new DiscogsRelease($discogsRelease);

        return Release::updateOrCreate(
            ['discogs_id' => $discogsRelease['id']],
            [
                'title' => $release->title(),
                'artist' => $release->artist() ?? 'Unknown Artist',
                'year' => $release->year(),
                'cover_url' => $release->coverUrl(),
                ...$release->details(),
                'raw' => $discogsRelease,
            ],
        );
    }
}
