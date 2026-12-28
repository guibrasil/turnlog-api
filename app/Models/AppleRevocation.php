<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * An Apple sign-in that Apple still has to revoke, because its account was
 * deleted here. It holds nothing that names the collector.
 */
#[Fillable(['apple_user_hash', 'refresh_token'])]
#[Hidden(['apple_user_hash', 'refresh_token'])]
class AppleRevocation extends Model
{
    public const null UPDATED_AT = null;

    /** Recognises someone who comes back, without keeping their Apple user id. */
    public static function hashOf(string $appleUserId): string
    {
        return hash_hmac('sha256', "apple-user|{$appleUserId}", (string) config('app.key'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
        ];
    }
}
