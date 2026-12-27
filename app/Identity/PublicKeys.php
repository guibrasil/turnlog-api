<?php

declare(strict_types=1);

namespace App\Identity;

use App\Exceptions\Identity\IdentityProviderUnavailableException;
use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The public keys a provider signs its tokens with. Providers replace them from
 * time to time, without notice.
 */
final class PublicKeys
{
    private const string ALGORITHM = 'RS256';

    private const int SECONDS_TO_KEEP = 3600;

    /** Anyone can send tokens with made-up key ids, and they must not make us flood the provider. */
    private const int SECONDS_BETWEEN_REFRESHES = 60;

    private const int SECONDS_TO_WAIT = 8;

    public function __construct(private readonly string $url) {}

    /** @throws IdentityProviderUnavailableException */
    public function find(string $keyId): ?Key
    {
        $keys = Cache::get($this->cacheKey());

        if ($keys === null || (! isset($keys[$keyId]) && $this->mayRefresh())) {
            $keys = $this->fetch();
            Cache::put($this->cacheKey(), $keys, self::SECONDS_TO_KEEP);
        }

        return isset($keys[$keyId]) ? JWK::parseKey($keys[$keyId], self::ALGORITHM) : null;
    }

    private function mayRefresh(): bool
    {
        return Cache::add("{$this->cacheKey()}:refreshed", true, self::SECONDS_BETWEEN_REFRESHES);
    }

    /**
     * @return array<string, array<string, mixed>> by key id
     *
     * @throws IdentityProviderUnavailableException
     */
    private function fetch(): array
    {
        try {
            $response = Http::timeout(self::SECONDS_TO_WAIT)->get($this->url);
        } catch (ConnectionException $e) {
            throw new IdentityProviderUnavailableException("Could not connect to {$this->url}.", previous: $e);
        }

        $keys = $response->successful() ? collect($response->json('keys')) : collect();
        $usable = $keys
            ->filter(fn (mixed $key): bool => is_array($key) && $this->isUsable($key))
            ->keyBy('kid')
            ->all();

        if ($usable === []) {
            throw new IdentityProviderUnavailableException("No keys from {$this->url} (status {$response->status()}).");
        }

        return $usable;
    }

    /** @param array<string, mixed> $key */
    private function isUsable(array $key): bool
    {
        return is_string($key['kid'] ?? null)
            && is_string($key['n'] ?? null)
            && is_string($key['e'] ?? null)
            && ($key['kty'] ?? null) === 'RSA'
            && ($key['alg'] ?? self::ALGORITHM) === self::ALGORITHM;
    }

    private function cacheKey(): string
    {
        return "identity-keys:{$this->url}";
    }
}
