<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\SocialProvider;
use App\Identity\GoogleIdentityProvider;
use App\Identity\ProviderIdentity;

/**
 * Accepts every token, and says that it belongs to the identity it was given.
 */
final class FakeIdentityProvider implements GoogleIdentityProvider
{
    private string $userId = 'google-1';

    private ?string $verifiedEmail = 'alex@example.com';

    private ?string $name = null;

    public function is(string $userId, ?string $verifiedEmail, ?string $name = null): void
    {
        [$this->userId, $this->verifiedEmail, $this->name] = [$userId, $verifiedEmail, $name];
    }

    public function identify(string $idToken): ProviderIdentity
    {
        return new ProviderIdentity(SocialProvider::Google, $this->userId, $this->verifiedEmail, $this->name);
    }
}
