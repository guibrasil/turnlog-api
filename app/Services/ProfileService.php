<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

class ProfileService
{
    /** @param array<string, mixed> $data */
    public function update(User $user, array $data): User
    {
        if (isset($data['name'])) {
            $user->name = $data['name'];
        }

        if (isset($data['email'])) {
            $user->email = $data['email'];
        }

        if (isset($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        return $user;
    }
}
