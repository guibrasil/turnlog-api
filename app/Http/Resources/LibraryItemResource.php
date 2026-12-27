<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\LibrarySort;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An item of the collection or the wishlist.
 */
class LibraryItemResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly LibrarySort $sort = LibrarySort::AddedAt,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'added_at' => $this->created_at->toIso8601ZuluString(),
            'section' => $this->sort->section($this->release),
            'release' => new CachedReleaseResource($this->release),
        ];
    }
}
