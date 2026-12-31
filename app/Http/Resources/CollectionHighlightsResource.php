<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CollectionItem;
use App\Services\CollectionHighlights;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @property CollectionHighlights $resource
 */
class CollectionHighlightsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'collection_count' => $this->resource->collectionCount,
            'wishlist_count' => $this->resource->wishlistCount,
            'weekly_picks' => array_map(fn (array $pick): array => [
                'week_of' => $pick['week_of'],
                'item' => new LibraryItemResource($pick['item']),
            ], $this->resource->weeklyPicks),
            'memories' => array_map(fn (array $memory): array => [
                'date' => $memory['date'],
                'added_count' => $memory['added_count'],
                'items' => $this->items($memory['items']),
            ], $this->resource->memories),
            'last_month' => $this->resource->lastMonth,
            'this_month' => $this->resource->thisMonth,
            'recently_added' => $this->items($this->resource->recentlyAdded),
        ];
    }

    /**
     * @param  Collection<int, CollectionItem>  $items
     * @return list<LibraryItemResource>
     */
    private function items(Collection $items): array
    {
        return $items->map(fn (CollectionItem $item): LibraryItemResource => new LibraryItemResource($item))->values()->all();
    }
}
