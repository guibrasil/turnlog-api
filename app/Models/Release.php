<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\SortKey;
use Database\Factories\ReleaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'discogs_id',
    'master_id',
    'title',
    'artist',
    'year',
    'cover_url',
    'label',
    'catalog_number',
    'country',
    'format',
    'genres',
    'styles',
    'raw',
])]
class Release extends Model
{
    /** @use HasFactory<ReleaseFactory> */
    use HasFactory;

    /** What Discogs, or this API, writes when there is no single artist. */
    private const array NOT_AN_ARTIST = ['', 'various', 'various artists', 'unknown artist'];

    /** Null when the record isn't by one artist, so that two compilations don't count as the same one. */
    public function artistForComparing(): ?string
    {
        $artist = mb_strtolower(trim($this->artist));

        return in_array($artist, self::NOT_AN_ARTIST, true) ? null : $artist;
    }

    /** @return Attribute<string, string> */
    protected function artist(): Attribute
    {
        return Attribute::set(fn (string $artist): array => [
            'artist' => $artist,
            'sort_artist' => SortKey::forArtist($artist),
        ]);
    }

    /** @return Attribute<string, string> */
    protected function title(): Attribute
    {
        return Attribute::set(fn (string $title): array => [
            'title' => $title,
            'sort_title' => SortKey::forTitle($title),
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discogs_id' => 'integer',
            'master_id' => 'integer',
            'year' => 'integer',
            'genres' => 'array',
            'styles' => 'array',
            'raw' => 'array',
        ];
    }
}
