<?php

declare(strict_types=1);

namespace App\Identity;

use App\Enums\ErrorCode;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use DomainException;
use Firebase\JWT\JWT;
use InvalidArgumentException;
use SensitiveParameter;
use stdClass;
use UnexpectedValueException;

/**
 * Proves that a provider made an identity token, that it made it for our app,
 * and that it is still valid.
 */
final class IdentityTokenChecker
{
    /** For clocks that differ between the provider and this server. */
    private const int LEEWAY_SECONDS = 60;

    private const int LONGEST_USER_ID = 255;

    /**
     * @param  array<int, string>  $issuers
     * @param  array<int, string>  $audiences
     */
    public function __construct(
        private readonly PublicKeys $keys,
        private readonly array $issuers,
        private readonly array $audiences,
    ) {}

    /**
     * Returns what the token says about the collector.
     *
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function check(#[SensitiveParameter] string $token): stdClass
    {
        $claims = $this->checkOrigin($token);

        return isset($claims->exp) && $this->isUserId($claims->sub ?? null) ? $claims : throw $this->refusal();
    }

    /**
     * Only proves that the provider made the token, and for our app. Enough for
     * a notification, which has no expiry, but never for signing in.
     *
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function checkOrigin(#[SensitiveParameter] string $token): stdClass
    {
        if ($this->audiences === []) {
            throw new IdentityProviderUnavailableException('No client id is set for this provider.');
        }

        $claims = $this->decode($token);

        $isForUs = in_array($claims->iss ?? null, $this->issuers, strict: true)
            && in_array($claims->aud ?? null, $this->audiences, strict: true);

        return $isForUs ? $claims : throw $this->refusal();
    }

    /** @throws IdentityException */
    private function decode(#[SensitiveParameter] string $token): stdClass
    {
        JWT::$leeway = self::LEEWAY_SECONDS;
        JWT::$timestamp = now()->getTimestamp();

        try {
            $key = $this->keys->find($this->keyId($token));

            // The key holds the algorithm, so the token can't choose a weaker one.
            return $key === null ? throw $this->refusal() : JWT::decode($token, $key);
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException) {
            // Without the reason, because the library's exceptions can hold the claims.
            throw $this->refusal();
        }
    }

    /** @throws IdentityException */
    private function keyId(#[SensitiveParameter] string $token): string
    {
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $token)[0]), associative: true);
        $keyId = is_array($header) ? ($header['kid'] ?? null) : null;

        return is_string($keyId) ? $keyId : throw $this->refusal();
    }

    private function isUserId(mixed $value): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= self::LONGEST_USER_ID;
    }

    private function refusal(): IdentityException
    {
        return new IdentityException(ErrorCode::IdentityTokenInvalid);
    }
}
