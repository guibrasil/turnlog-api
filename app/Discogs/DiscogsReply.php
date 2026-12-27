<?php

declare(strict_types=1);

namespace App\Discogs;

use App\Exceptions\Discogs\DiscogsIncompleteReplyException;

/**
 * Checks that a Discogs reply has what the app can't do without. Everything
 * else may be missing, because collectors write these records.
 */
final readonly class DiscogsReply
{
    private const array PAGE_NUMBERS = ['page', 'pages', 'per_page', 'items'];

    public function __construct(private mixed $body) {}

    /**
     * @return array<string, mixed>
     *
     * @throws DiscogsIncompleteReplyException
     */
    public function release(): array
    {
        return $this->accept($this->isAlbum($this->body));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws DiscogsIncompleteReplyException
     */
    public function results(): array
    {
        return $this->accept($this->hasResults());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws DiscogsIncompleteReplyException
     */
    public function pageOfResults(): array
    {
        return $this->accept($this->hasResults() && $this->hasPageNumbers());
    }

    /** @return array<string, mixed> */
    private function accept(bool $isComplete): array
    {
        return $isComplete
            ? $this->body
            : throw new DiscogsIncompleteReplyException('Discogs sent an unreadable or incomplete reply.');
    }

    private function hasResults(): bool
    {
        $results = is_array($this->body) ? ($this->body['results'] ?? null) : null;

        return is_array($results)
            && array_is_list($results)
            && collect($results)->every($this->isAlbum(...));
    }

    private function hasPageNumbers(): bool
    {
        $pagination = $this->body['pagination'] ?? null;

        return is_array($pagination)
            && collect(self::PAGE_NUMBERS)->every(fn (string $key): bool => is_int($pagination[$key] ?? null));
    }

    private function isAlbum(mixed $album): bool
    {
        return is_array($album)
            && is_int($album['id'] ?? null)
            && $album['id'] > 0
            && is_string($album['title'] ?? null)
            && trim($album['title']) !== '';
    }
}
