<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What Apple tells us about a collector's Apple Account.
 */
enum AppleEvent
{
    case StoppedUsingApple;
    case DeletedAppleAccount;

    /** Nothing in Turnlog depends on it, such as a change to email forwarding. */
    case Other;

    public static function fromType(string $type): self
    {
        return match ($type) {
            'consent-revoked' => self::StoppedUsingApple,
            // Apple's page says "deleted", and developers have also received "delete".
            'account-deleted', 'account-delete' => self::DeletedAppleAccount,
            default => self::Other,
        };
    }
}
