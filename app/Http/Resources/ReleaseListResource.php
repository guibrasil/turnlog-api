<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Release;
use App\Services\LibraryStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A list of albums, each with what the collector already has of it.
 */
class ReleaseListResource extends JsonResource
{
    /**
     * @param  Collection<int, Release>  $releases
     * @param  array<int, LibraryStatus>  $library  keyed by Discogs id
     */
    public function __construct(
        private readonly Collection $releases,
        private readonly array $library,
    ) {
        parent::__construct($releases);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->releases
                ->map(fn (Release $release): ReleaseResource => new ReleaseResource(
                    $release,
                    $this->library[$release->discogs_id],
                ))
                ->all(),
        ];
    }
}
