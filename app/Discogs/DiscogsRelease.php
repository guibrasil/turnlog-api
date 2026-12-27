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
