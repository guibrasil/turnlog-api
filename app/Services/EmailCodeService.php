<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ErrorCode;
use App\Exceptions\EmailCodeException;
use App\Mail\SignInCodeMail;
use App\Models\EmailCode;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;

class EmailCodeService
{
    public function __construct(private readonly SessionService $sessions) {}

    /**
     * Never looks for an account, so the answer can't reveal whether there is
     * one. The email is sent at once, because the hosting has no queue worker.
     */
    public function send(string $email): void
    {
        $reviewCode = $this->appReviewCode($email);
        $code = $reviewCode ?? $this->newCode();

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

        if ($reviewCode === null) {
            Mail::to($email)->send(new SignInCodeMail($code));
        }
    }

    /**
     * The code is used and the account saved together, so a failure halfway
     * leaves the code working.
     *
     * @throws EmailCodeException
     */
    public function signIn(string $email, #[SensitiveParameter] string $code, string $deviceName): UserSession
    {
        $emailCode = $this->check($email, $code);

        $session = $this->sessions->saveTogether(function () use ($emailCode, $email, $deviceName): UserSession {
            $this->markAsUsed($emailCode);

            return $this->sessions->startWithConfirmedEmail($email, $deviceName);
        });

        // The hosting may have no scheduler. This runs after the answer is sent, so it can't delay or break it.
        defer(function (): void {
            $this->deleteExpired();
            $this->sessions->deleteUnused();
        });

        return $session;
    }

    /** Keeps codes for a day, so that a late try still says "expired". */
    private function deleteExpired(): void
    {
        EmailCode::where('expires_at', '<', now()->subDay())->delete();
    }

    /**
     * Counts the try before comparing the code, in one statement that the
     * database runs for one request at a time. Requests that arrive together
     * therefore can't get more than the allowed tries.
     *
     * @throws EmailCodeException
     */
    private function check(string $email, #[SensitiveParameter] string $code): EmailCode
    {
        $emailCode = EmailCode::firstWhere('email', $email);

        if ($emailCode === null) {
            throw new EmailCodeException(ErrorCode::CodeInvalid);
        }

        $counted = EmailCode::whereKey($emailCode->id)
            ->where('code_hash', $emailCode->code_hash)
            ->whereNull('used_at')
            ->where('attempts', '<', EmailCode::MAX_ATTEMPTS)
            ->where('expires_at', '>', now())
            ->increment('attempts');

        if ($counted === 1 && hash_equals($emailCode->code_hash, EmailCode::hashOf($email, $code))) {
            return $emailCode;
        }

        throw new EmailCodeException($this->reasonForRefusal($emailCode->fresh()));
    }

    /** @param ?EmailCode $emailCode null when it was deleted with its account in the meantime */
    private function reasonForRefusal(?EmailCode $emailCode): ErrorCode
    {
        return match (true) {
            $emailCode === null,
            $emailCode->used_at !== null => ErrorCode::CodeInvalid,
            $emailCode->attempts >= EmailCode::MAX_ATTEMPTS => ErrorCode::CodeAttemptsExceeded,
            $emailCode->expires_at->lessThanOrEqualTo(now()) => ErrorCode::CodeExpired,
            default => ErrorCode::CodeInvalid,
        };
    }

    /** @throws EmailCodeException when another request has just used or replaced the code */
    private function markAsUsed(EmailCode $emailCode): void
    {
        $marked = EmailCode::whereKey($emailCode->id)
            ->where('code_hash', $emailCode->code_hash)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        if ($marked === 0) {
            throw new EmailCodeException(ErrorCode::CodeInvalid);
        }
    }

    /**
     * The fixed code for Apple's reviewers, who can't read our emails. Returns
     * null for every other address, and unless both settings are complete.
     */
    private function appReviewCode(string $email): ?string
    {
        $reviewEmail = EmailAddress::normalize((string) config('auth.app_review.email'));
        $code = (string) config('auth.app_review.code');

        return $email === $reviewEmail && preg_match('/^[0-9]{6}$/D', $code) === 1 ? $code : null;
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }
}
