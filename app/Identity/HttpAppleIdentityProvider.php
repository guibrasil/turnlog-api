<?php

declare(strict_types=1);

namespace App\Identity;

use App\Enums\ErrorCode;
use App\Enums\SocialProvider;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

final class HttpAppleIdentityProvider implements AppleIdentityProvider
{
    private const string KEYS_URL = 'https://appleid.apple.com/auth/keys';

    private const string TOKEN_URL = 'https://appleid.apple.com/auth/token';

    private const string REVOKE_URL = 'https://appleid.apple.com/auth/revoke';

    private const string ISSUER = 'https://appleid.apple.com';

    private const int SECONDS_TO_WAIT = 8;

    private readonly IdentityTokenChecker $tokens;

    private readonly AppleClientSecret $clientSecret;

    public function __construct(
        private readonly ?string $clientId,
        ?string $teamId,
        ?string $keyId,
        #[SensitiveParameter] ?string $privateKey,
    ) {
        $this->tokens = new IdentityTokenChecker(
            keys: new PublicKeys(self::KEYS_URL),
            issuers: [self::ISSUER],
            audiences: blank($clientId) ? [] : [$clientId],
        );
        $this->clientSecret = new AppleClientSecret($clientId, $teamId, $keyId, $privateKey);
    }

    public function identify(#[SensitiveParameter] string $identityToken, #[SensitiveParameter] string $nonce): ProviderIdentity
    {
        $claims = $this->tokens->check($identityToken);
        $tokenNonce = $claims->nonce ?? null;

        if (! is_string($tokenNonce) || ! hash_equals(hash('sha256', $nonce), $tokenNonce)) {
            throw $this->refusal();
        }

        return new ProviderIdentity(
            provider: SocialProvider::Apple,
            userId: $claims->sub,
            verifiedEmail: VerifiedEmail::from($claims),
        );
    }

    public function refreshToken(#[SensitiveParameter] string $authorizationCode, ProviderIdentity $identity): string
    {
        $response = $this->exchange($authorizationCode);
        $refreshToken = $response->json('refresh_token');
        $identityToken = $response->json('id_token');

        if (! is_string($refreshToken) || $refreshToken === '' || ! is_string($identityToken)) {
            throw new IdentityProviderUnavailableException('Apple answered without the tokens.');
        }

        // Otherwise the code of one collector could be saved in the account of another.
        if ($this->tokens->check($identityToken)->sub !== $identity->userId) {
            throw $this->refusal();
        }

        return $refreshToken;
    }

    public function revoke(#[SensitiveParameter] string $refreshToken): void
    {
        $response = $this->send(self::REVOKE_URL, [
            'token' => $refreshToken,
            'token_type_hint' => 'refresh_token',
        ]);

        if (! $response->successful() && ! $this->isInvalidGrant($response)) {
            throw $this->unexpected($response, 'revocation');
        }
    }

    public function readNotification(#[SensitiveParameter] string $payload): AppleNotification
    {
        return AppleNotification::from($this->tokens->checkOrigin($payload)) ?? throw $this->refusal();
    }

    /**
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    private function exchange(#[SensitiveParameter] string $authorizationCode): Response
    {
        $response = $this->send(self::TOKEN_URL, [
            'code' => $authorizationCode,
            'grant_type' => 'authorization_code',
        ]);

        return match (true) {
            $response->successful() => $response,
            $this->isInvalidGrant($response) => throw $this->refusal(),
            default => throw $this->unexpected($response, 'exchange'),
        };
    }

    /**
     * @param  array<string, string>  $fields
     *
     * @throws IdentityProviderUnavailableException
     */
    private function send(string $url, #[SensitiveParameter] array $fields): Response
    {
        try {
            return Http::asForm()->timeout(self::SECONDS_TO_WAIT)->post($url, [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret->make(),
                ...$fields,
            ]);
        } catch (ConnectionException $e) {
            throw new IdentityProviderUnavailableException("Could not connect to {$url}.", previous: $e);
        }
    }

    /** The code or token is wrong, used or too old. Any other error is about our settings, or Apple itself. */
    private function isInvalidGrant(Response $response): bool
    {
        return $response->json('error') === 'invalid_grant';
    }

    private function unexpected(Response $response, string $request): IdentityProviderUnavailableException
    {
        $error = $response->json('error');
        $reason = is_string($error) ? $error : 'no reason';

        return new IdentityProviderUnavailableException("Apple refused the {$request} (status {$response->status()}, {$reason}).");
    }

    private function refusal(): IdentityException
    {
        return new IdentityException(ErrorCode::IdentityTokenInvalid);
    }
}
