<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\AppleEvent;
use App\Enums\SocialProvider;
use App\Identity\AppleIdentityProvider;
use App\Identity\AppleNotification;
use App\Identity\ProviderIdentity;

/**
 * Accepts every token, and says that it belongs to the same Apple Account.
 */
final class FakeAppleIdentityProvider implements AppleIdentityProvider
{
    public const string USER_ID = 'apple-1';

    public const string EMAIL = 'alex@privaterelay.appleid.com';

    public function identify(string $identityToken, string $nonce): ProviderIdentity
    {
        return new ProviderIdentity(SocialProvider::Apple, self::USER_ID, self::EMAIL);
    }

    public function refreshToken(string $authorizationCode, ProviderIdentity $identity): string
    {
        return 'refresh-1';
    }

    public function revoke(string $refreshToken): void {}

    /** @param string $payload The kind of event, as Apple names it. */
    public function readNotification(string $payload): AppleNotification
    {
        return new AppleNotification(AppleEvent::fromType($payload), self::USER_ID, now());
    }
}
