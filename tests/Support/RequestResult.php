<?php

declare(strict_types=1);

namespace Tests\Support;

final readonly class RequestResult
{
    /**
     * @param  ?array<string, mixed>  $body
     * @param  list<string>  $errors  What it wrote in the log.
     * @param  list<string>  $queries
     */
    public function __construct(
        public int $status,
        public ?array $body,
        public array $errors,
        public array $queries,
    ) {}
}
