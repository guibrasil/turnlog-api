<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountDeletionService
{
    private const int ATTEMPTS_AFTER_DEADLOCK = 3;

    public function __construct(private readonly AppleRevocationService $appleRevocations) {}

    /**
     * Deletes the account and everything personal, or nothing. The database
     * deletes the lists and linked accounts with the user, and the shared
     * releases stay. Does nothing when another request has just deleted it.
     *
     * Apple is asked after the answer is sent, so it can't delay or stop a deletion.
     */
    public function delete(User $user): void
    {
        $revocationIds = DB::transaction(function () use ($user): array {
            // In the order a sign-in uses them, so the two can't block each other.
            EmailCode::where('email', $user->email)->delete();
            $account = User::lockForUpdate()->find($user->id);

            if ($account === null) {
                return [];
            }

            $revocationIds = $this->appleRevocations->saveFor($account);

            // No foreign key deletes these.
            $account->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $account->email)->delete();

            $account->delete();

            return $revocationIds;
        }, self::ATTEMPTS_AFTER_DEADLOCK);

        if ($revocationIds !== []) {
            defer(fn () => array_map($this->appleRevocations->attempt(...), $revocationIds));
        }
    }
}
