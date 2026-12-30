<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What one cleanup has done with the log files.
 */
final readonly class OldLogCleanupResult
{
    public function __construct(
        public int $deleted,
        public int $kept,
        public int $failed,
    ) {}
}
