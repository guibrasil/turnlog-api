<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\SignInCodeMail;
use App\Models\EmailCode;
use Illuminate\Support\Facades\Mail;

class EmailCodeService
{
    /**
     * Never looks for an account, so the answer can't reveal whether there is
     * one. The email is sent at once, because the hosting has no queue worker.
     */
    public function send(string $email): void
    {
        $code = $this->newCode();

        // One statement, so a try on the old code can't count against the new one.
        EmailCode::upsert(
            [
                'email' => $email,
                'code_hash' => EmailCode::hashOf($email, $code),
                'attempts' => 0,
                'expires_at' => now()->addSeconds(EmailCode::LIFETIME_SECONDS),
                'used_at' => null,
            ],
            uniqueBy: ['email'],
            update: ['code_hash', 'attempts', 'expires_at', 'used_at'],
        );

        Mail::to($email)->send(new SignInCodeMail($code));
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }
}
