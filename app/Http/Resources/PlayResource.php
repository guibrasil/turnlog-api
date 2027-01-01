<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Discogs\DiscogsTracklist;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A play, with the length of the album so that the app knows when it ends.
 */
class PlayResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $tracklist = $this->collectionItem->release->raw['tracklist'] ?? null;

        return [
            'id' => $this->id,
            'played_at' => $this->played_at->toIso8601ZuluString(),
            'duration_seconds' => (new DiscogsTracklist($tracklist))->durationInSeconds(),
        ];
    }
}
