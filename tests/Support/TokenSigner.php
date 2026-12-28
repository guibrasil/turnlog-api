<?php

declare(strict_types=1);

namespace Tests\Support;

use Firebase\JWT\JWT;

/**
 * Signs identity tokens as Apple and Google do, with keys made for the tests.
 */
final class TokenSigner
{
    /** @var array<string, array{private: string, jwk: array<string, string>}> */
    private static array $keys = [];

    /**
     * The key as the provider would publish it.
     *
     * @return array<string, string>
     */
    public static function publicKey(string $keyId = 'key-1'): array
    {
        return self::key($keyId)['jwk'];
    }

    public static function privateKey(string $keyId = 'key-1'): string
    {
        return self::key($keyId)['private'];
    }

    /** @param array<string, mixed> $claims */
    public static function sign(array $claims, string $keyId = 'key-1', ?string $signedBy = null, string $algorithm = 'RS256'): string
    {
        return JWT::encode($claims, self::key($signedBy ?? $keyId)['private'], $algorithm, $keyId);
    }

    /** @return array{private: string, jwk: array<string, string>} */
    private static function key(string $keyId): array
    {
        return self::$keys[$keyId] ??= self::newKey($keyId);
    }

    /** @return array{private: string, jwk: array<string, string>} */
    private static function newKey(string $keyId): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return [
            'private' => $private,
            'jwk' => [
                'kty' => 'RSA',
                'use' => 'sig',
                'alg' => 'RS256',
                'kid' => $keyId,
                'n' => JWT::urlsafeB64Encode($rsa['n']),
                'e' => JWT::urlsafeB64Encode($rsa['e']),
            ],
        ];
    }
}
