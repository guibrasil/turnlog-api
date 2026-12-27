<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * An album with its tracks.
 */
class ReleaseDetailResource extends ReleaseResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $tracks = $this->raw['tracklist'] ?? null;

        return [
            ...parent::toArray($request),
            'tracklist' => collect(is_array($tracks) ? $tracks : [])
                ->filter(fn (mixed $t): bool => is_array($t) && ($t['type_'] ?? 'track') === 'track')
                ->values()
                ->map(fn (array $t) => [
                    'position' => $t['position'] ?? '',
                    'title' => $t['title'] ?? '',
                    'duration' => ($t['duration'] ?? '') ?: null,
                ]),
        ];
    }
}
