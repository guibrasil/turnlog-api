<?php

declare(strict_types=1);

namespace App\Identity;

use App\Enums\SocialProvider;
use SensitiveParameter;

final class HttpGoogleIdentityProvider implements GoogleIdentityProvider
{
    private const string KEYS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const array ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    private readonly IdentityTokenChecker $tokens;

    /** @param array<int, string> $clientIds */
    public function __construct(array $clientIds)
    {
        $this->tokens = new IdentityTokenChecker(new PublicKeys(self::KEYS_URL), self::ISSUERS, $clientIds);
    }

    public function identify(#[SensitiveParameter] string $idToken): ProviderIdentity
    {
        $claims = $this->tokens->check($idToken);
        $name = $claims->name ?? null;

        return new ProviderIdentity(
            provider: SocialProvider::Google,
            userId: $claims->sub,
            verifiedEmail: VerifiedEmail::from($claims),
            name: is_string($name) ? $name : null,
        );
    }
}
