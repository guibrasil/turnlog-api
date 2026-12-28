<?php

declare(strict_types=1);

namespace App\Identity;

use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use SensitiveParameter;

interface AppleIdentityProvider
{
    /**
     * @param  string  $nonce  the original value, whose SHA-256 the app gave to Apple
     *
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function identify(#[SensitiveParameter] string $identityToken, #[SensitiveParameter] string $nonce): ProviderIdentity;

    /**
     * Exchanges a code, which works once, for the token that lets us end the
     * link with Apple when the collector deletes their account.
     *
     * @throws IdentityException when the code is not valid, or belongs to another collector
     * @throws IdentityProviderUnavailableException
     */
    public function refreshToken(#[SensitiveParameter] string $authorizationCode, ProviderIdentity $identity): string;

    /**
     * Ends the link between the collector's Apple Account and our app. A token
     * that no longer works needs nothing more, so it is accepted too.
     *
     * @throws IdentityProviderUnavailableException when Apple doesn't confirm it
     */
    public function revoke(#[SensitiveParameter] string $refreshToken): void;

    /**
     * @throws IdentityException when it is not from Apple, or not for our app
     * @throws IdentityProviderUnavailableException
     */
    public function readNotification(#[SensitiveParameter] string $payload): AppleNotification;
}
