<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Release;
use Illuminate\Support\Collection;

/**
 * One page of a Discogs search. The numbers are Discogs' own, so they count
 * every pressing.
 */
final readonly class ReleaseSearchPage
{
    /** @param Collection<int, Release> $releases */
    public function __construct(
        public Collection $releases,
        public int $page,
        public int $pages,
        public int $perPage,
        public int $total,
    ) {}
}
