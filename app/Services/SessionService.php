<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

class SessionService
{
    /**
     * Signs in the owner of an email address, and creates the account the first
     * time. Call it only when the collector has proved that the address is theirs.
     */
    public function startWithConfirmedEmail(string $email, string $deviceName): UserSession
    {
        $user = User::firstOrCreate(['email' => $email]);
        $isNewUser = $user->wasRecentlyCreated;

        if ($user->email_verified_at === null) {
            // Someone else could have signed up with this address before it was confirmed.
            $user->tokens()->delete();
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return new UserSession(
            token: $user->createToken($deviceName)->plainTextToken,
            user: $user,
            isNewUser: $isNewUser,
        );
    }

    /** Other devices stay signed in. */
    public function end(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
