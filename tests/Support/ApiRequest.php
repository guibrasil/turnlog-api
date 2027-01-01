<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * A request for RequestProcess to send.
 */
final class ApiRequest
{
    private string $cacheStore = 'array';

    /** @var list<array<string, mixed>> */
    private array $discogs = [];

    private function __construct(
        public readonly string $method,
        public readonly string $uri,
        private readonly string $content,
        private readonly string $type,
        public readonly ?string $token,
    ) {}

    /** @param array<string, mixed> $body */
    public static function json(string $method, string $path, array $body = [], ?string $token = null): self
    {
        return new self($method, "/api/v1/{$path}", json_encode((object) $body, JSON_THROW_ON_ERROR), 'application/json', $token);
    }

    public static function picture(string $jpeg, string $token): self
    {
        return new self('PUT', '/api/v1/profile/picture', $jpeg, 'image/jpeg', $token);
    }

    /** @param array<string, mixed> $release What Discogs knows about an album that isn't saved yet. */
    public function whenDiscogsHas(array $release): self
    {
        $this->discogs[] = $release;

        return $this;
    }

    /** Counts requests in the database, as a server with CACHE_STORE=database does. */
    public function countedInDatabase(): self
    {
        $this->cacheStore = 'database';

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'method' => $this->method,
            'uri' => $this->uri,
            'token' => $this->token,
            'type' => $this->type,
            'content' => base64_encode($this->content),
            'discogs' => $this->discogs,
            'cache' => $this->cacheStore,
        ];
    }
}
