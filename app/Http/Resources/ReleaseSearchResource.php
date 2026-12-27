<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Release;
use App\Services\LibraryStatus;
use App\Services\ReleaseSearchPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One page of search results.
 *
 * @property ReleaseSearchPage $resource
 */
class ReleaseSearchResource extends JsonResource
{
    /** @param array<int, LibraryStatus> $library keyed by Discogs id */
    public function __construct(
        ReleaseSearchPage $page,
        private readonly array $library,
    ) {
        parent::__construct($page);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->resource->releases
                ->map(fn (Release $release): ReleaseResource => new ReleaseResource(
                    $release,
                    $this->library[$release->discogs_id],
                ))
                ->all(),
            'meta' => [
                'page' => $this->resource->page,
                'pages' => $this->resource->pages,
                'per_page' => $this->resource->perPage,
                'total' => $this->resource->total,
            ],
        ];
    }
}
