<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\LibraryStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An album, the same wherever it appears. Its id is always a Discogs release id.
 */
class ReleaseResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly ?LibraryStatus $library = null,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->discogs_id,
            'master_id' => $this->master_id,
            'title' => $this->title,
            'artist' => $this->artist,
            'year' => $this->year,
            'cover_url' => $this->cover_url,
            'label' => $this->label,
            'catalog_number' => $this->catalog_number,
            'country' => $this->country,
            'format' => $this->format,
            'genres' => $this->genres ?? [],
            'styles' => $this->styles ?? [],
            'library' => $this->when($this->library !== null, fn (): array => [
                'collection_item_id' => $this->library->collectionItemId,
                'wishlist_item_id' => $this->library->wishlistItemId,
                'owns_other_pressing' => $this->library->ownsOtherPressing,
            ]),
        ];
    }
}
