<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What a collection is made of.
 */
final readonly class CollectionStats
{
    /**
     * @param  list<array{decade: int, count: int}>  $decades
     * @param  list<array{name: string, count: int}>  $genres
     */
    public function __construct(
        public int $collectionCount,
        public int $wishlistCount,
        public array $decades,
        public array $genres,
    ) {}
}
