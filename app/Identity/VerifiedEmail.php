<?php

declare(strict_types=1);

namespace App\Identity;

use App\Support\EmailAddress;
use stdClass;

final class VerifiedEmail
{
    /** Returns null for an address that is missing, not verified, or that we don't accept. */
    public static function from(stdClass $claims): ?string
    {
        $email = $claims->email ?? null;

        // Sent as text by some providers.
        $isVerified = in_array($claims->email_verified ?? null, [true, 'true'], strict: true);

        if (! is_string($email) || ! $isVerified) {
            return null;
        }

        $email = EmailAddress::normalize($email);

        return EmailAddress::isAccepted($email) ? $email : null;
    }
}
