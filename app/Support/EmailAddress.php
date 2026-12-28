<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Validator;

final class EmailAddress
{
    /**
     * Only plain ASCII addresses are accepted. MySQL can treat "é" and "e" as
     * equal, so a lookalike address could otherwise open someone else's account.
     */
    public const array RULES = ['bail', 'required', 'string', 'max:255', 'email:filter'];

    public static function isAccepted(string $email): bool
    {
        return Validator::make(['email' => $email], ['email' => self::RULES])->passes();
    }

    /** Hide My Email gives an address of its own, which forwards to the real one. */
    public static function isHiddenByApple(string $email): bool
    {
        return str_ends_with($email, '@privaterelay.appleid.com');
    }

    /** Every email is saved, searched and limited in this form. */
    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }
}
