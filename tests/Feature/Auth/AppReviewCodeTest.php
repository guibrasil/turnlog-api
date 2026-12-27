<?php

declare(strict_types=1);

use App\Mail\SignInCodeMail;
use App\Models\EmailCode;
use Illuminate\Support\Facades\Mail;

function turnOnAppReview(?string $email = 'Review@Example.com', ?string $code = '024680'): void
{
    config(['auth.app_review' => ['email' => $email, 'code' => $code]]);
}

function requestCode(string $email): void
{
    test()->postJson('/api/v1/auth/email-codes', ['email' => $email])
        ->assertAccepted()
        ->assertExactJson(['data' => ['resend_in' => 30, 'expires_in' => 600]]);
}

beforeEach(fn () => Mail::fake());

it('is off by default', function (): void {
    expect(config('auth.app_review'))->toBe(['email' => null, 'code' => null]);
});

it('signs in the review address with the fixed code, without an email', function (): void {
    turnOnAppReview();

    requestCode('review@example.com');

    Mail::assertNothingSent();
    verifyCode('024680', ['email' => 'review@example.com'])
        ->assertOk()
        ->assertJsonPath('data.user.email', 'review@example.com');
});

it('needs the code to be requested, and it works once each time', function (): void {
    turnOnAppReview();
    $review = ['email' => 'review@example.com'];

    verifyCode('024680', $review)->assertJsonPath('error.code', 'code_invalid');
    requestCode('review@example.com');
    verifyCode('024680', $review)->assertOk();
    verifyCode('024680', $review)->assertJsonPath('error.code', 'code_invalid');

    $this->travel(31)->seconds();
    requestCode('review@example.com');
    verifyCode('024680', $review)->assertOk()->assertJsonPath('data.is_new_user', false);
});

it('keeps the limits and the expiry', function (): void {
    turnOnAppReview();
    requestCode('review@example.com');
    $this->postJson('/api/v1/auth/email-codes', ['email' => 'review@example.com'])->assertTooManyRequests();

    foreach (range(1, 5) as $try) {
        verifyCode('999999', ['email' => 'review@example.com'])->assertUnprocessable();
    }

    verifyCode('024680', ['email' => 'review@example.com'])->assertJsonPath('error.code', 'code_attempts_exceeded');
    $this->travel(10)->minutes();
    requestCode('review@example.com');
    $this->travel(10)->minutes();
    verifyCode('024680', ['email' => 'review@example.com'])->assertJsonPath('error.code', 'code_expired');
});

it('never gives the fixed code to another address', function (): void {
    turnOnAppReview();

    requestCode('alex@example.com');

    Mail::assertSent(SignInCodeMail::class, fn (SignInCodeMail $mail): bool => $mail->hasTo('alex@example.com'));
    expect(EmailCode::sole()->code_hash)->not->toBe(EmailCode::hashOf('alex@example.com', '024680'));
});

it('stays off unless both settings are complete', function (?string $email, ?string $code): void {
    turnOnAppReview($email, $code);

    requestCode('review@example.com');

    Mail::assertSentCount(1);
    expect(EmailCode::sole()->code_hash)->not->toBe(EmailCode::hashOf('review@example.com', (string) $code));
})->with([
    'no code' => ['review@example.com', null],
    'an empty code' => ['review@example.com', ''],
    'a short code' => ['review@example.com', '1234'],
    'a code with letters' => ['review@example.com', 'abcdef'],
    'no email' => [null, '024680'],
    'an empty email' => ['', '024680'],
]);
