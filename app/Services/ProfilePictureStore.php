<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ProfilePictureException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use SensitiveParameter;
use Throwable;

/**
 * The picture files. Each account has its own folder, so nothing of it can be
 * left behind when the folder is deleted.
 */
class ProfilePictureStore
{
    public const string DISK = 'profile-pictures';

    /** @throws ProfilePictureException */
    public function write(int $userId, #[SensitiveParameter] string $version, #[SensitiveParameter] string $jpeg): void
    {
        try {
            $this->disk()->put($this->path($userId, $version), $jpeg);
        } catch (Throwable $e) {
            throw ProfilePictureException::whenSaving($e);
        }
    }

    /**
     * Returns null when the file is not there.
     *
     * @throws ProfilePictureException
     */
    public function read(int $userId, #[SensitiveParameter] string $version): ?string
    {
        $path = $this->path($userId, $version);

        try {
            return $this->disk()->exists($path) ? $this->disk()->get($path) : null;
        } catch (Throwable $e) {
            // Replaced or removed just after we looked.
            if (! $this->disk()->exists($path)) {
                return null;
            }

            throw ProfilePictureException::whenOpening($e);
        }
    }

    /** @throws ProfilePictureException */
    public function delete(int $userId, #[SensitiveParameter] string $version): void
    {
        try {
            $this->disk()->delete($this->path($userId, $version));
        } catch (Throwable $e) {
            throw ProfilePictureException::whenDeleting($e);
        }
    }

    /**
     * Deletes what an earlier failure may have left.
     *
     * @throws ProfilePictureException
     */
    public function deleteAllExcept(int $userId, #[SensitiveParameter] ?string $version): void
    {
        try {
            $current = $version === null ? [] : [$this->path($userId, $version)];
            $this->disk()->delete(array_diff($this->disk()->files((string) $userId), $current));
        } catch (Throwable $e) {
            throw ProfilePictureException::whenDeleting($e);
        }
    }

    /** @throws ProfilePictureException */
    public function deleteAll(int $userId): void
    {
        try {
            $this->disk()->deleteDirectory((string) $userId);
        } catch (Throwable $e) {
            throw ProfilePictureException::whenDeleting($e);
        }
    }

    private function path(int $userId, #[SensitiveParameter] string $version): string
    {
        return "{$userId}/{$version}.jpg";
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
