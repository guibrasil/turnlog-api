<?php

declare(strict_types=1);

namespace App\Support;

final class EmailAddress
{
    /**
     * Only plain ASCII addresses are accepted. MySQL can treat "é" and "e" as
     * equal, so a lookalike address could otherwise open someone else's account.
     */
    public const array RULES = ['bail', 'required', 'string', 'max:255', 'email:filter'];

    /** Every email is saved, searched and limited in this form. */
    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }
}
