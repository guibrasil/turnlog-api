<?php

declare(strict_types=1);

namespace App\Identity;

use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use SensitiveParameter;

interface GoogleIdentityProvider
{
    /**
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function identify(#[SensitiveParameter] string $idToken): ProviderIdentity;
}
