<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Collection;
use App\Models\Play;
use App\Models\Release;

/**
 * The artists and styles of the last few plays, which suggestions avoid for variety.
 */
final readonly class RecentPlays
{
    private const int COUNT = 3;

    /**
     * @param  list<string>  $artists  As returned by Release::artistForComparing.
     * @param  list<string>  $styles
     */
    private function __construct(private array $artists, private array $styles) {}

    public static function of(Collection $collection): self
    {
        $releases = $collection->plays()
            ->latest('played_at')
            ->latest('plays.id')
            ->limit(self::COUNT)
            ->with('collectionItem.release:id,artist,styles')
            ->get()
            ->toBase()
            ->map(fn (Play $play): Release => $play->collectionItem->release);

        return new self(
            artists: $releases->map->artistForComparing()->filter()->values()->all(),
            styles: $releases->flatMap(fn (Release $release): array => $release->styles ?? [])->all(),
        );
    }

    public function haveArtistOf(Release $release): bool
    {
        return in_array($release->artistForComparing(), $this->artists, true);
    }

    /** @param list<string> $styles */
    public function shareStyleWith(array $styles): bool
    {
        return array_intersect($styles, $this->styles) !== [];
    }
}
