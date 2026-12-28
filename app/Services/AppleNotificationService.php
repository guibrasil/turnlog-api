<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AppleEvent;
use App\Enums\SocialProvider;
use App\Exceptions\AccountDeletedException;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use App\Identity\AppleIdentityProvider;
use App\Identity\AppleNotification;
use App\Models\SocialAccount;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Keeps accounts in step with what collectors do in their Apple Account.
 */
class AppleNotificationService
{
    private const int ATTEMPTS_AFTER_DEADLOCK = 3;

    public function __construct(
        private readonly AppleIdentityProvider $apple,
        private readonly SessionService $sessions,
        private readonly AccountDeletionService $accountDeletion,
    ) {}

    /**
     * Apple can send the same notification again, so receiving one twice is harmless.
     *
     * @throws IdentityException when it is not from Apple, or not for our app
     * @throws IdentityProviderUnavailableException
     */
    public function receive(#[SensitiveParameter] string $payload): void
    {
        $notification = $this->apple->readNotification($payload);

        if ($notification->event === AppleEvent::Other) {
            return;
        }

        try {
            DB::transaction(fn () => $this->apply($notification), self::ATTEMPTS_AFTER_DEADLOCK);
        } catch (AccountDeletedException) {
            // Another request has just deleted it, so there is nothing to change.
        }
    }

    private function apply(AppleNotification $notification): void
    {
        $account = $this->find($notification);

        if ($account === null) {
            return;
        }

        $account->user->tokens()->delete();

        if ($notification->event === AppleEvent::StoppedUsingApple) {
            // Without a new date, because the date is that of the latest Apple sign-in.
            SocialAccount::withoutTimestamps(fn () => $account->update(['refresh_token' => null]));

            return;
        }

        $account->delete();

        if ($this->canNoLongerBeOpened($account)) {
            $this->accountDeletion->delete($account->user);
        }
    }

    /** Returns null for someone we don't know, or who has signed in with Apple again since. */
    private function find(AppleNotification $notification): ?SocialAccount
    {
        $found = SocialAccount::where('provider', SocialProvider::Apple)
            ->where('provider_user_id', $notification->userId)
            ->first();

        if ($found === null) {
            return null;
        }

        $this->sessions->lockAccount($found->user_id);

        // Read again, because a sign-in may have changed it while we waited.
        return SocialAccount::whereKey($found->id)
            ->where('updated_at', '<=', $notification->happenedAt)
            ->lockForUpdate()
            ->first();
    }

    /** A Hide My Email address stops working with its Apple Account, so no code can reach it. */
    private function canNoLongerBeOpened(SocialAccount $deleted): bool
    {
        return EmailAddress::isHiddenByApple($deleted->user->email)
            && $deleted->user->socialAccounts()->doesntExist();
    }
}
