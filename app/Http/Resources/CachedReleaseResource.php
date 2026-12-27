<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CachedReleaseResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly ?bool $inCollection = null,
        private readonly ?bool $inWishlist = null,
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
            'in_collection' => $this->when($this->inCollection !== null, $this->inCollection),
            'in_wishlist' => $this->when($this->inWishlist !== null, $this->inWishlist),
        ];
    }
}
