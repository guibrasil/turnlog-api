<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

class SessionService
{
    public const int UNUSED_DAYS = 180;

    /**
     * Signs in the owner of an email address, and creates the account the first
     * time. Call it only when the collector has proved that the address is theirs.
     */
    public function startWithConfirmedEmail(string $email, string $deviceName): UserSession
    {
        return $this->start($this->ownerOfConfirmedEmail($email), $deviceName);
    }

    /** Finds or creates the account, under the same condition. */
    public function ownerOfConfirmedEmail(string $email): User
    {
        $user = User::firstOrCreate(['email' => $email]);

        if ($user->email_verified_at === null) {
            // Someone else could have signed up with this address before it was confirmed.
            $user->tokens()->delete();
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    public function start(User $user, string $deviceName): UserSession
    {
        return new UserSession(
            token: $user->createToken($deviceName)->plainTextToken,
            user: $user,
            isNewUser: $user->wasRecentlyCreated,
        );
    }

    /** Other devices stay signed in. */
    public function end(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    /** Checked on each request, so an old token stops working even before it is deleted. */
    public function isInUse(PersonalAccessToken $token): bool
    {
        return ($token->last_used_at ?? $token->created_at)->greaterThanOrEqualTo(now()->subDays(self::UNUSED_DAYS));
    }

    public function deleteUnused(): void
    {
        $limit = now()->subDays(self::UNUSED_DAYS);

        PersonalAccessToken::where('last_used_at', '<', $limit)
            ->orWhere(fn (Builder $query): Builder => $query
                ->whereNull('last_used_at')
                ->where('created_at', '<', $limit))
            ->delete();
    }
}
