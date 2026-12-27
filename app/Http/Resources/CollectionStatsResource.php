<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\CollectionStats;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property CollectionStats $resource
 */
class CollectionStatsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'collection_count' => $this->resource->collectionCount,
            'wishlist_count' => $this->resource->wishlistCount,
            'decades' => $this->resource->decades,
            'genres' => $this->resource->genres,
        ];
    }
}
