<?php

declare(strict_types=1);

namespace App\Discogs;

use Illuminate\Support\Str;

/**
 * Reads the details we save from a Discogs release. Collectors write these
 * records, so any field can be missing or empty.
 */
final readonly class DiscogsRelease
{
    private const int MAX_LENGTH = 255;

    /** @param array<string, mixed> $raw */
    public function __construct(private array $raw) {}

    /**
     * Reads a search result, which holds the same details under other names.
     *
     * @param  array<string, mixed>  $result
     */
    public static function fromSearchResult(array $result): self
    {
        $title = is_string($result['title'] ?? null) ? $result['title'] : '';
        [$artist, $album] = str_contains($title, ' - ') ? explode(' - ', $title, 2) : ['', $title];

        return new self([
            'id' => $result['id'] ?? null,
            'master_id' => $result['master_id'] ?? null,
            'title' => $album,
            'artists' => [['name' => $artist]],
            'year' => $result['year'] ?? null,
            'images' => [['uri' => $result['cover_image'] ?? null], ['uri' => $result['thumb'] ?? null]],
            'labels' => [['name' => data_get($result, 'label.0'), 'catno' => $result['catno'] ?? null]],
            'country' => $result['country'] ?? null,
            'formats' => ($result['formats'] ?? []) ?: [['descriptions' => $result['format'] ?? null]],
            'genres' => $result['genre'] ?? null,
            'styles' => $result['style'] ?? null,
        ]);
    }

    public function title(): ?string
    {
        return $this->text($this->raw['title'] ?? null);
    }

    public function artist(): ?string
    {
        return $this->text(data_get($this->raw, 'artists.0.name'));
    }

    /** The primary image, or else the first one with an address. */
    public function coverUrl(): ?string
    {
        $images = $this->raw['images'] ?? null;

        return collect(is_array($images) ? $images : [])
            ->filter(fn (mixed $image): bool => $this->text(data_get($image, 'uri')) !== null)
            ->sortBy(fn (array $image): int => ($image['type'] ?? null) === 'primary' ? 0 : 1)
            ->value('uri');
    }

    /** Discogs sends 0 when the year is unknown. */
    public function year(): ?int
    {
        $year = $this->positiveInteger('year');

        return $year !== null && $year <= 9999 ? $year : null;
    }

    /**
     * @return array{
     *     master_id: ?int,
     *     label: ?string,
     *     catalog_number: ?string,
     *     country: ?string,
     *     format: ?string,
     *     genres: list<string>,
     *     styles: list<string>,
     * }
     */
    public function details(): array
    {
        return [
            'master_id' => $this->positiveInteger('master_id'),
            'label' => $this->text(data_get($this->raw, 'labels.0.name')),
            'catalog_number' => $this->text(data_get($this->raw, 'labels.0.catno')),
            'country' => $this->text($this->raw['country'] ?? null),
            'format' => $this->format(),
            'genres' => $this->texts($this->raw['genres'] ?? null),
            'styles' => $this->texts($this->raw['styles'] ?? null),
        ];
    }

    private function format(): ?string
    {
        return $this->text(implode(', ', $this->texts([
            data_get($this->raw, 'formats.0.name'),
            ...$this->texts(data_get($this->raw, 'formats.0.descriptions')),
        ])));
    }

    private function positiveInteger(string $key): ?int
    {
        $value = filter_var($this->raw[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $value === false ? null : $value;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? Str::substr(trim($value), 0, self::MAX_LENGTH) : null;
    }

    /** @return list<string> */
    private function texts(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter(array_map($this->text(...), $values))) : [];
    }
}
