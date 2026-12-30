<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Something failed with a profile picture. It says only which kind of error it
 * was: the original message can hold the picture's address, so it must not
 * reach the log.
 */
final class ProfilePictureException extends RuntimeException
{
    public static function whenSaving(Throwable $cause): self
    {
        return self::because('saved', $cause);
    }

    public static function whenOpening(Throwable $cause): self
    {
        return self::because('opened', $cause);
    }

    public static function whenDeleting(Throwable $cause): self
    {
        return self::because('deleted', $cause);
    }

    private static function because(string $action, Throwable $cause): self
    {
        if ($cause instanceof self) {
            return $cause;
        }

        return new self("The profile picture could not be {$action}: ".$cause::class." ({$cause->getCode()}).");
    }
}
