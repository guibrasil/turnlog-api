<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SocialProvider;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use App\Identity\AppleIdentityProvider;
use App\Models\AppleRevocation;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Ends the link with Apple of deleted accounts. Each revocation is saved until
 * Apple accepts it, so a deletion never depends on Apple.
 */
class AppleRevocationService
{
    /** So that a token Apple never accepts isn't kept for ever. */
    public const int DAYS_TO_TRY = 30;

    public function __construct(private readonly AppleIdentityProvider $apple) {}

    /**
     * Call it in the transaction that deletes the account, so that neither can
     * happen without the other.
     *
     * @return array<int, int> the ids of the saved revocations
     */
    public function saveFor(User $user): array
    {
        return $user->socialAccounts()
            ->where('provider', SocialProvider::Apple)
            ->whereNotNull('refresh_token')
            ->get()
            ->map(fn (SocialAccount $account): int => AppleRevocation::insertGetId([
                'apple_user_hash' => AppleRevocation::hashOf($account->provider_user_id),
                // Copied as it is, still encrypted, so an unreadable token can't stop a deletion.
                'refresh_token' => $account->getRawOriginal('refresh_token'),
                'created_at' => now(),
            ]))
            ->all();
    }

    /** Someone who signs up again needs the link that a late revocation would end. */
    public function cancelFor(string $appleUserId): void
    {
        AppleRevocation::where('apple_user_hash', AppleRevocation::hashOf($appleUserId))->delete();
    }

    /** Returns false, and keeps the revocation for later, when Apple doesn't accept it. */
    public function attempt(int $revocationId): bool
    {
        $revocation = AppleRevocation::find($revocationId);

        if ($revocation === null) {
            return true;
        }

        try {
            $this->apple->revoke($revocation->refresh_token);
        } catch (IdentityProviderUnavailableException|DecryptException $e) {
            report($e);

            return false;
        }

        $revocation->delete();

        return true;
    }

    /** Tries every waiting revocation once, and gives up on those that have failed for too long. */
    public function attemptAll(): AppleRevocationResult
    {
        $ids = AppleRevocation::orderBy('id')->pluck('id');
        $failed = $ids->reject($this->attempt(...));
        $givenUp = $this->giveUp($failed);

        return new AppleRevocationResult(
            revoked: $ids->count() - $failed->count(),
            waiting: $failed->count() - $givenUp,
            givenUp: $givenUp,
        );
    }

    /** @param Collection<int, int> $failedIds */
    private function giveUp(Collection $failedIds): int
    {
        $givenUp = AppleRevocation::whereKey($failedIds)
            ->where('created_at', '<=', now()->subDays(self::DAYS_TO_TRY))
            ->delete();

        if ($givenUp > 0) {
            Log::error('Gave up revoking Apple sign-ins after '.self::DAYS_TO_TRY.' days.', ['count' => $givenUp]);
        }

        return $givenUp;
    }
}
