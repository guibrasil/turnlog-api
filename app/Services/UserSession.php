<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use SensitiveParameter;

/**
 * What an app receives after signing in, whatever the method.
 */
final readonly class UserSession
{
    public function __construct(
        #[SensitiveParameter] public string $token,
        public User $user,
        public bool $isNewUser,
    ) {}
}
