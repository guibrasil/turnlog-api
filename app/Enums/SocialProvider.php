<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The accounts a collector can sign in with, besides an email code.
 */
enum SocialProvider: string
{
    case Apple = 'apple';
    case Google = 'google';
}
