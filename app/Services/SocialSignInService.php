<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ErrorCode;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use App\Identity\AppleIdentityProvider;
use App\Identity\GoogleIdentityProvider;
use App\Identity\ProviderIdentity;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Str;
use SensitiveParameter;

class SocialSignInService
{
    private const int LONGEST_NAME = 255;

    public function __construct(
        private readonly AppleIdentityProvider $apple,
        private readonly GoogleIdentityProvider $google,
        private readonly SessionService $sessions,
        private readonly AppleRevocationService $appleRevocations,
    ) {}

    /**
     * Without a refresh token the sign-in fails, because the account could then
     * never be revoked at Apple.
     *
     * @param  string|null  $name  Apple gives it to the app only the first time, and never puts it in the token
     *
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function signInWithApple(
        #[SensitiveParameter] string $identityToken,
        #[SensitiveParameter] string $authorizationCode,
        #[SensitiveParameter] string $nonce,
        ?string $name,
        string $deviceName,
    ): UserSession {
        $identity = $this->apple->identify($identityToken, $nonce);
        $refreshToken = $this->apple->refreshToken($authorizationCode, $identity);

        return $this->signIn($identity, $name, $deviceName, $refreshToken);
    }

    /**
     * @throws IdentityException
     * @throws IdentityProviderUnavailableException
     */
    public function signInWithGoogle(#[SensitiveParameter] string $idToken, string $deviceName): UserSession
    {
        $identity = $this->google->identify($idToken);

        return $this->signIn($identity, $identity->name, $deviceName);
    }

    /** @throws IdentityException */
    private function signIn(
        ProviderIdentity $identity,
        ?string $name,
        string $deviceName,
        #[SensitiveParameter] ?string $refreshToken = null,
    ): UserSession {
        $openAccount = function () use ($identity, $name, $deviceName, $refreshToken): UserSession {
            $account = $this->find($identity) ?? $this->link($identity);

            if ($refreshToken !== null) {
                // Always a new date, even for the same token: Apple's older notifications are then ignored.
                $account->fill(['refresh_token' => $refreshToken])->touch();
                $this->appleRevocations->cancelFor($identity->userId);
            }

            $this->saveFirstName($account->user, $name);

            return $this->sessions->start($account->user, $deviceName);
        };

        $session = $this->sessions->saveTogether($openAccount);

        defer(fn () => $this->sessions->deleteUnused());

        return $session;
    }

    /** By the provider's user id, because the email can change. */
    private function find(ProviderIdentity $identity): ?SocialAccount
    {
        $account = SocialAccount::where('provider', $identity->provider)
            ->where('provider_user_id', $identity->userId)
            ->first();

        if ($account !== null) {
            $this->sessions->lockAccount($account->user_id);
        }

        return $account;
    }

    /**
     * Only an email that the provider has verified can open an existing account.
     *
     * @throws IdentityException
     */
    private function link(ProviderIdentity $identity): SocialAccount
    {
        if ($identity->verifiedEmail === null) {
            throw new IdentityException(ErrorCode::EmailNotVerified);
        }

        $user = $this->sessions->ownerOfConfirmedEmail($identity->verifiedEmail);

        return $user->socialAccounts()
            ->create(['provider' => $identity->provider, 'provider_user_id' => $identity->userId])
            ->setRelation('user', $user);
    }

    private function saveFirstName(User $user, ?string $name): void
    {
        if ($user->name === null && filled($name)) {
            $user->update(['name' => Str::substr(trim($name), 0, self::LONGEST_NAME)]);
        }
    }
}
