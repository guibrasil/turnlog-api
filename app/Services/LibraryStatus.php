<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What a collector already has of one release.
 */
final readonly class LibraryStatus
{
    public function __construct(
        public ?int $collectionItemId = null,
        public ?int $wishlistItemId = null,
        public bool $ownsOtherPressing = false,
    ) {}
}
