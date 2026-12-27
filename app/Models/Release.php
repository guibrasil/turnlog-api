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
