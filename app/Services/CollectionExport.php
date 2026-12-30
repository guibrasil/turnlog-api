<?php

declare(strict_types=1);

namespace App\Services;

/**
 * A finished CSV file, ready to be sent.
 */
final readonly class CollectionExport
{
    /** @param resource $contents */
    public function __construct(
        public string $filename,
        public int $size,
        private mixed $contents,
    ) {}

    public function send(): void
    {
        rewind($this->contents);
        fpassthru($this->contents);
    }
}
