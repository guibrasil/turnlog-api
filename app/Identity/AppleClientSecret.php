<?php

declare(strict_types=1);

namespace App\Identity;

use App\Exceptions\Identity\IdentityProviderUnavailableException;
use Firebase\JWT\JWT;
use SensitiveParameter;

/**
 * Proves to Apple that a request comes from our server. Apple gives a private
 * key instead of a password, and each request is signed with it.
 */
final class AppleClientSecret
{
    private const int LIFETIME_SECONDS = 300;

    public function __construct(
        private readonly ?string $clientId,
        private readonly ?string $teamId,
        private readonly ?string $keyId,
        #[SensitiveParameter] private readonly ?string $privateKey,
    ) {}

    /** @throws IdentityProviderUnavailableException */
    public function make(): string
    {
        if (blank($this->clientId) || blank($this->teamId) || blank($this->keyId)) {
            throw new IdentityProviderUnavailableException('The Apple settings are incomplete.');
        }

        $key = openssl_pkey_get_private((string) base64_decode((string) $this->privateKey, strict: true));

        if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_EC) {
            throw new IdentityProviderUnavailableException('The Apple private key is missing or not valid.');
        }

        return JWT::encode([
            'iss' => $this->teamId,
            'iat' => now()->getTimestamp(),
            'exp' => now()->addSeconds(self::LIFETIME_SECONDS)->getTimestamp(),
            'aud' => 'https://appleid.apple.com',
            'sub' => $this->clientId,
        ], $key, 'ES256', $this->keyId);
    }
}
