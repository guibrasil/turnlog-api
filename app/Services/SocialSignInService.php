<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ErrorCode;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use App\Identity\GoogleIdentityProvider;
use App\Identity\ProviderIdentity;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

class SocialSignInService
{
    private const int LONGEST_NAME = 255;

    public function __construct(
        private readonly GoogleIdentityProvider $google,
        private readonly SessionService $sessions,
    ) {}

    /**
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function signInWithGoogle(#[SensitiveParameter] string $idToken, string $deviceName): UserSession
    {
        return $this->signIn($this->google->identify($idToken), $deviceName);
    }

    /** @throws IdentityException */
    private function signIn(ProviderIdentity $identity, string $deviceName): UserSession
    {
        // Two first sign-ins at the same moment can't both save the account. The second one then finds it.
        $session = retry(
            times: 2,
            callback: fn (): UserSession => DB::transaction(
                fn (): UserSession => $this->sessions->start($this->owner($identity), $deviceName),
            ),
            when: fn (Throwable $e): bool => $e instanceof UniqueConstraintViolationException,
        );

        defer(fn () => $this->sessions->deleteUnused());

        return $session;
    }

    /**
     * The provider's user id decides. The email is only used the first time,
     * and only when the provider says it is verified.
     *
     * @throws IdentityException
     */
    private function owner(ProviderIdentity $identity): User
    {
        $user = SocialAccount::where('provider', $identity->provider)
            ->where('provider_user_id', $identity->userId)
            ->first()
            ?->user;

        $user ??= $this->link($identity);

        if ($user->name === null && filled($identity->name)) {
            $user->update(['name' => Str::substr(trim($identity->name), 0, self::LONGEST_NAME)]);
        }

        return $user;
    }

    /** @throws IdentityException */
    private function link(ProviderIdentity $identity): User
    {
        if ($identity->verifiedEmail === null) {
            throw new IdentityException(ErrorCode::EmailNotVerified);
        }

        $user = $this->sessions->ownerOfConfirmedEmail($identity->verifiedEmail);
        $user->socialAccounts()->create([
            'provider' => $identity->provider,
            'provider_user_id' => $identity->userId,
        ]);

        return $user;
    }
}
