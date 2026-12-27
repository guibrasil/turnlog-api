<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Release;

/**
 * The ways to sort a collection or wishlist, each with its own section headings.
 */
enum LibrarySort: string
{
    case AddedAt = 'added_at';
    case Artist = 'artist';
    case Title = 'title';
    case Year = 'year';

    public function defaultOrder(): SortOrder
    {
        return $this === self::AddedAt ? SortOrder::Descending : SortOrder::Ascending;
    }

    /** The heading to show above the release, or an empty string for none. */
    public function section(Release $release): string
    {
        return match ($this) {
            self::AddedAt => '',
            self::Artist => $this->letter((string) $release->sort_artist),
            self::Title => $this->letter((string) $release->sort_title),
            self::Year => $release->year === null ? 'Unknown' : intdiv($release->year, 10).'0s',
        };
    }

    private function letter(string $sortKey): string
    {
        return preg_match('/^[a-z]/', $sortKey) === 1 ? strtoupper($sortKey[0]) : '#';
    }
}
