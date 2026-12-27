<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/**
 * The latest sign-in code sent to an email address. There is one row for each
 * address, so a new code always replaces the previous one.
 */
#[Fillable(['email', 'code_hash', 'attempts', 'expires_at', 'used_at'])]
#[Hidden(['code_hash'])]
class EmailCode extends Model
{
    public const int LIFETIME_SECONDS = 600;

    public const int RESEND_SECONDS = 30;

    public const int MAX_ATTEMPTS = 5;

    public $timestamps = false;

    /** Needs the app key, because a plain hash of 6 digits is quick to guess. */
    public static function hashOf(string $email, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', "{$email}|{$code}", (string) config('app.key'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
