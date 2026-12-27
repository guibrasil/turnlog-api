<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Discogs\DiscogsTracklist;
use Illuminate\Http\Request;

/**
 * An album with its tracks, grouped by side.
 */
class ReleaseDetailResource extends ReleaseResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'sides' => (new DiscogsTracklist($this->raw['tracklist'] ?? null))->sides(),
        ];
    }
}
