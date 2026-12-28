<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountDeletedException;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class SessionService
{
    public const int UNUSED_DAYS = 180;

    private const int ATTEMPTS_AFTER_DEADLOCK = 3;

    /**
     * Saves everything a sign-in changes, or nothing. It starts again when
     * another request has just created or deleted the same account.
     *
     * @param  Closure(): UserSession  $signIn
     */
    public function saveTogether(Closure $signIn): UserSession
    {
        return retry(
            times: 2,
            callback: fn (): UserSession => DB::transaction($signIn, self::ATTEMPTS_AFTER_DEADLOCK),
            when: fn (Throwable $e): bool => $e instanceof UniqueConstraintViolationException
                || $e instanceof AccountDeletedException,
        );
    }

    /**
     * Makes a deletion wait until this transaction ends. Without it, a deletion
     * could finish halfway through a sign-in, which would then leave a token behind.
     *
     * @throws AccountDeletedException when the deletion came first
     */
    public function lockAccount(int $userId): void
    {
        if (User::whereKey($userId)->lockForUpdate()->value('id') === null) {
            throw new AccountDeletedException;
        }
    }

    /**
     * Signs in the owner of an email address, and creates the account the first
     * time. Call it only when the collector has proved that the address is theirs,
     * and inside saveTogether().
     */
    public function startWithConfirmedEmail(string $email, string $deviceName): UserSession
    {
        return $this->start($this->ownerOfConfirmedEmail($email), $deviceName);
    }

    /** Finds or creates the account, under the same conditions. */
    public function ownerOfConfirmedEmail(string $email): User
    {
        $user = User::firstOrCreate(['email' => $email]);
        $this->lockAccount($user->id);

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
