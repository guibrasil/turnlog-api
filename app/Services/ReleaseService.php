<?php

declare(strict_types=1);

namespace App\Services;

use App\Discogs\DiscogsClient;
use App\Discogs\DiscogsRelease;
use App\Exceptions\ReleaseNotFoundException;
use App\Models\Release;
use Illuminate\Support\Collection;

class ReleaseService
{
    public function __construct(
        private readonly DiscogsClient $discogs,
        private readonly ReleaseImporter $importer,
    ) {}

    /** Shows one pressing of each album, the first that Discogs lists. */
    public function search(string $query, int $page = 1): ReleaseSearchPage
    {
        $response = $this->discogs->searchReleases($query, $page);
        $pagination = $response['pagination'] ?? [];

        return new ReleaseSearchPage(
            releases: $this->readResults($response)
                ->unique(fn (Release $release): string => $release->master_id === null
                    ? "release {$release->discogs_id}"
                    : "master {$release->master_id}")
                ->values(),
            page: $pagination['page'] ?? 1,
            pages: $pagination['pages'] ?? 1,
            perPage: $pagination['per_page'] ?? 50,
            total: $pagination['items'] ?? 0,
        );
    }

    public function find(int $discogsId): Release
    {
        return Release::where('discogs_id', $discogsId)->first()
            ?? $this->importer->import($this->discogs->getRelease($discogsId));
    }

    public function findByBarcode(string $barcode): Release
    {
        $results = $this->discogs->searchByBarcode($barcode)['results'] ?? [];

        if (empty($results)) {
            throw new ReleaseNotFoundException("No release found for barcode {$barcode}.");
        }

        $discogsId = (int) $results[0]['id'];

        $cached = Release::where('discogs_id', $discogsId)->first();
        if ($cached !== null) {
            return $cached;
        }

        return $this->importer->import(
            $this->discogs->getRelease($discogsId),
        );
    }

    /**
     * Search results are not saved: they become a record only when opened or added.
     *
     * @param  array<string, mixed>  $response
     * @return Collection<int, Release>
     */
    private function readResults(array $response): Collection
    {
        return collect($response['results'] ?? [])->map(function (array $result): Release {
            $release = DiscogsRelease::fromSearchResult($result);

            return new Release([
                'discogs_id' => $result['id'],
                'title' => $release->title() ?? '',
                'artist' => $release->artist() ?? '',
                'year' => $release->year(),
                'cover_url' => $release->coverUrl(),
                ...$release->details(),
            ]);
        });
    }
}
