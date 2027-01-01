<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AlbumSet;
use Closure;
use Illuminate\Support\Collection;
use Random\Randomizer;

/**
 * Chooses a varied few among the records that could be suggested. The last one is a
 * surprise, which doesn't have to suit the weather, time, season or day.
 */
final readonly class SuggestionPicker
{
    /** Enough to change the order of similar records, and never of very different ones. */
    private const float MOST_LUCK = 10;

    public function __construct(private Randomizer $randomizer) {}

    /**
     * Best first. Another pressing of an album that was already picked, or that is in
     * `$seenAlbums`, comes only when nothing else is left, and last.
     *
     * @param  Collection<int, SuggestionCandidate>  $candidates
     * @return list<SuggestionCandidate>
     */
    public function pick(Collection $candidates, int $count, AlbumSet $seenAlbums): array
    {
        $ranked = $candidates
            ->sortByDesc(fn (SuggestionCandidate $candidate): float => $candidate->points() + $this->randomizer->getFloat(0, self::MOST_LUCK))
            ->values();
        $hasSurprise = $ranked->count() > $count;
        $albums = new AlbumSet;
        $artists = [];
        $new = [];
        $repeated = [];

        foreach (range(1, min($hasSurprise ? $count - 1 : $count, $ranked->count())) as $ignored) {
            $position = $this->mostVaried($ranked, $albums, $artists, $seenAlbums)->keys()->first();
            /** @var SuggestionCandidate $pick */
            $pick = $ranked->pull($position);
            $release = $pick->item->release;

            if ($albums->has($release) || $seenAlbums->has($release)) {
                $repeated[] = $pick;
            } else {
                $new[$position] = $pick;
            }

            $albums->add($release);
            $artists[] = $release->artistForComparing();
        }

        // The position is the rank, which an artist picked twice would otherwise upset.
        ksort($new);

        return [
            ...array_values($new),
            ...$repeated,
            ...$hasSurprise ? [$this->surprise($this->mostVaried($ranked, $albums, $artists, $seenAlbums))] : [],
        ];
    }

    /**
     * @param  Collection<int, SuggestionCandidate>  $candidates
     * @param  list<?string>  $artists
     * @return Collection<int, SuggestionCandidate>
     */
    private function mostVaried(Collection $candidates, AlbumSet $albums, array $artists, AlbumSet $seenAlbums): Collection
    {
        return $this->prefer($candidates, [
            fn (SuggestionCandidate $candidate): bool => ! $albums->has($candidate->item->release),
            fn (SuggestionCandidate $candidate): bool => $candidate->item->release->artistForComparing() === null
                || ! in_array($candidate->item->release->artistForComparing(), $artists, true),
            fn (SuggestionCandidate $candidate): bool => ! $seenAlbums->has($candidate->item->release),
        ]);
    }

    /** @param Collection<int, SuggestionCandidate> $candidates */
    private function surprise(Collection $candidates): SuggestionCandidate
    {
        $pool = $this->prefer($candidates, [
            fn (SuggestionCandidate $candidate): bool => $candidate->suitsMood(),
            fn (SuggestionCandidate $candidate): bool => ! $candidate->isLikeRecentPlays(),
            fn (SuggestionCandidate $candidate): bool => ! $candidate->hasPlays(),
            fn (SuggestionCandidate $candidate): bool => $candidate->hasRested(),
        ])->values();

        return $pool[$this->randomizer->getInt(0, $pool->count() - 1)];
    }

    /**
     * Applies each wish in turn, and skips one that no record would meet.
     *
     * @param  Collection<int, SuggestionCandidate>  $candidates
     * @param  list<Closure(SuggestionCandidate): bool>  $wishes
     * @return Collection<int, SuggestionCandidate>
     */
    private function prefer(Collection $candidates, array $wishes): Collection
    {
        foreach ($wishes as $wish) {
            $matches = $candidates->filter($wish);
            $candidates = $matches->isEmpty() ? $candidates : $matches;
        }

        return $candidates;
    }
}
