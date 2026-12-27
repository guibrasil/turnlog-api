<?php

declare(strict_types=1);

namespace App\Discogs;

/**
 * Reads the tracks of a Discogs release and groups them by side.
 *
 * @phpstan-type Track array{position: string, title: string, duration: ?string}
 */
final readonly class DiscogsTracklist
{
    /** A, AA, A1, AA1, A1a, Ba, A-1. Not CD1-1, which is a disc. */
    private const string SIDE = '/^(AA|[A-Z])(?:[a-z]|[\s.-]*\d.*)?$/';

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

    /** @return list<Track> */
    private function tracks(mixed $entries): array
    {
        return collect(is_array($entries) ? $entries : [])
            ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type_'] ?? 'track') !== 'heading')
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
