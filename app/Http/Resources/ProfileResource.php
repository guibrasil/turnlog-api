<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProfileResource extends UserResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'collection_count' => $this->collection_items_count ?? 0,
            'wishlist_count' => $this->wishlist_items_count ?? 0,
        ];
    }
}
