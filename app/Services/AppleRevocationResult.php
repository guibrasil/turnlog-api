<?php

declare(strict_types=1);

namespace App\Services;

/**
 * How many waiting revocations one run has settled.
 */
final readonly class AppleRevocationResult
{
    public function __construct(
        public int $revoked,
        public int $waiting,
        public int $givenUp,
    ) {}
}
