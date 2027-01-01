<?php

declare(strict_types=1);

namespace App\Discogs;

use Illuminate\Support\Collection;

/**
 * Reads the tracks of a Discogs release, groups them by side and adds up their lengths.
 *
 * @phpstan-type Track array{position: string, title: string, duration: ?string}
 */
final readonly class DiscogsTracklist
{
    /** A, AA, A1, AA1, A1a, Ba, A-1. Not CD1-1, which is a disc. */
    private const string SIDE = '/^(AA|[A-Z])(?:[a-z]|[\s.-]*\d.*)?$/';

    /** 3:19, 63:20 and 1:02:45. Anyone can edit Discogs, and anything else is not guessed. */
    private const string LENGTH = '/^(?:(\d{1,2}):(?=[0-5]\d:))?(\d{1,3}):([0-5]\d)$/D';

    public function __construct(private mixed $tracklist) {}

    /**
     * Tracks without a side share one group, whose name is null.
     *
     * @return list<array{name: ?string, tracks: list<Track>}>
     */
    public function sides(): array
    {
        $sides = [];

        foreach ($this->tracks($this->tracklist) as $track) {
            $name = preg_match(self::SIDE, $track['position'], $match) === 1 ? $match[1] : null;

            $sides[$name ?? '']['name'] = $name;
            $sides[$name ?? '']['tracks'][] = $track;
        }

        return array_values($sides);
    }

    /** Null when there are no tracks, or when the length of any of them is unknown. */
    public function durationInSeconds(): ?int
    {
        return $this->totalLength($this->tracklist);
    }

    private function totalLength(mixed $entries): ?int
    {
        $lengths = $this->withoutHeadings($entries)->map($this->length(...));

        return $lengths->isEmpty() || $lengths->containsStrict(null) ? null : $lengths->sum();
    }

    /**
     * The parts count only when the entry has no length of its own.
     *
     * @param  array<string, mixed>  $entry
     */
    private function length(array $entry): ?int
    {
        if (preg_match(self::LENGTH, $this->text($entry, 'duration'), $match) === 1) {
            $seconds = (int) $match[1] * 3600 + (int) $match[2] * 60 + (int) $match[3];

            // No track lasts nothing, so 0:00 means that nobody knew.
            if ($seconds > 0) {
                return $seconds;
            }
        }

        return $this->totalLength($entry['sub_tracks'] ?? null);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function withoutHeadings(mixed $entries): Collection
    {
        return collect(is_array($entries) ? $entries : [])
            ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type_'] ?? 'track') !== 'heading');
    }

    /** @return list<Track> */
    private function tracks(mixed $entries): array
    {
        return $this->withoutHeadings($entries)
            ->flatMap(fn (array $entry): array => $this->parts($entry) ?: [$this->track($entry)])
            ->values()
            ->all();
    }

    /**
     * A medley or a symphony can hold its tracks inside one entry. They are
     * needed only when the entry doesn't say where it is on the record.
     *
     * @param  array<string, mixed>  $entry
     * @return list<Track>
     */
    private function parts(array $entry): array
    {
        return $this->text($entry, 'position') === '' ? $this->tracks($entry['sub_tracks'] ?? null) : [];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return Track
     */
    private function track(array $entry): array
    {
        return [
            'position' => $this->text($entry, 'position'),
            'title' => $this->text($entry, 'title'),
            'duration' => $this->text($entry, 'duration') ?: null,
        ];
    }

    /** @param array<string, mixed> $entry */
    private function text(array $entry, string $key): string
    {
        return is_string($entry[$key] ?? null) ? trim($entry[$key]) : '';
    }
}
