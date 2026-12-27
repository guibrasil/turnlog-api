<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

class ProfileService
{
    public function rename(User $user, string $name): User
    {
        $user->update(['name' => $name]);

        return $user;
    }
}
