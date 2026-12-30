<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountDeletedException;
use App\Exceptions\PictureRefusedException;
use App\Exceptions\ProfilePictureException;
use App\Models\User;
use App\Support\SquarePicture;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

class ProfilePictureService
{
    private const int ATTEMPTS_AFTER_DEADLOCK = 3;

    public function __construct(private readonly ProfilePictureStore $files) {}

    /**
     * Saves a copy of the picture and replaces the old one. When anything fails,
     * the old one stays.
     *
     * @throws PictureRefusedException
     * @throws ProfilePictureException
     * @throws AuthenticationException when the account has just been deleted
     */
    public function save(User $user, #[SensitiveParameter] string $image): User
    {
        $jpeg = SquarePicture::from($image);
        // A new one each time, so a new picture always has a new address.
        $version = Str::random(40);

        try {
            $replaced = DB::transaction(
                fn (): ?string => $this->replace($user->id, $version, $jpeg),
                self::ATTEMPTS_AFTER_DEADLOCK,
            );
        } catch (AccountDeletedException) {
            throw new AuthenticationException;
        } catch (Throwable $e) {
            $this->deleteOrLeave($user->id, $version);

            throw ProfilePictureException::whenSaving($e);
        }

        if ($replaced !== null) {
            $this->deleteOrLeave($user->id, $replaced);
        }

        return $user->forceFill(['picture_version' => $version])->syncOriginal();
    }

    /**
     * Does nothing without a picture. The files go first, so we never say that a
     * picture is gone while a file is left.
     *
     * @throws ProfilePictureException
     * @throws AuthenticationException when the account has just been deleted
     */
    public function remove(User $user): User
    {
        try {
            DB::transaction(function () use ($user): void {
                $account = User::lockForUpdate()->find($user->id) ?? throw new AccountDeletedException;

                $this->files->deleteAll($account->id);
                $account->forceFill(['picture_version' => null])->save();
            }, self::ATTEMPTS_AFTER_DEADLOCK);
        } catch (AccountDeletedException) {
            throw new AuthenticationException;
        }

        return $user->forceFill(['picture_version' => null])->syncOriginal();
    }

    /** Returns null unless it is the collector's current picture. */
    public function open(User $user, #[SensitiveParameter] string $version): ?string
    {
        return $user->picture_version === $version ? $this->files->read($user->id, $version) : null;
    }

    /**
     * The lock makes changes to one account wait for each other, and for its deletion.
     *
     * @return ?string the version that was replaced
     */
    private function replace(int $userId, #[SensitiveParameter] string $version, #[SensitiveParameter] string $jpeg): ?string
    {
        $account = User::lockForUpdate()->find($userId) ?? throw new AccountDeletedException;
        $replaced = $account->picture_version;

        $this->files->deleteAllExcept($userId, $replaced);
        $this->files->write($userId, $version, $jpeg);
        $account->forceFill(['picture_version' => $version])->save();

        return $replaced;
    }

    /** Nobody can open a file that is left, and the next change deletes it. */
    private function deleteOrLeave(int $userId, #[SensitiveParameter] string $version): void
    {
        try {
            $this->files->delete($userId, $version);
        } catch (ProfilePictureException $e) {
            report($e);
        }
    }
}
