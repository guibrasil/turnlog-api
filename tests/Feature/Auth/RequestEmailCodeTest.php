<?php

declare(strict_types=1);

use App\Mail\SignInCodeMail;
use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

const EMAIL_CODES = '/api/v1/auth/email-codes';

/** The code in the last email sent to an address. */
function lastCodeSentTo(string $email): string
{
    return Mail::sent(SignInCodeMail::class, fn (SignInCodeMail $mail): bool => $mail->hasTo($email))->last()->code();
}

/** Sends one request from its own IP address, so only the limits per email apply. */
function requestCodeFromNewAddress(string $email): TestResponse
{
    static $host = 0;
    $host++;

    return test()->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($host, 250).'.'.($host % 250 + 1)])
        ->postJson(EMAIL_CODES, ['email' => $email]);
}

/** Runs the action with the normal log going to a new file, and returns what was written. */
function logWrittenDuring(Closure $action): string
{
    $path = tempnam(sys_get_temp_dir(), 'turnlog-log-');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path, 'logging.channels.single.level' => 'debug']);

    try {
        $action();

        return (string) file_get_contents($path);
    } finally {
        unlink($path);
    }
}

describe('answer', function (): void {
    beforeEach(fn () => Mail::fake());

    it('emails a 6-digit code', function (): void {
        $this->postJson(EMAIL_CODES, ['email' => 'alex@example.com'])
            ->assertAccepted()
            ->assertExactJson(['data' => ['resend_in' => 30, 'expires_in' => 600]]);

        Mail::assertSentCount(1);
        expect(lastCodeSentTo('alex@example.com'))->toMatch('/^\d{6}$/');
    });

    it('is the same whether or not the account exists', function (): void {
        User::factory()->create(['email' => 'known@example.com']);

        $known = requestCodeFromNewAddress('known@example.com');
        $unknown = requestCodeFromNewAddress('unknown@example.com');

        $headers = fn (TestResponse $response): array => collect($response->headers->all())->except('date')->all();
        expect($known->status())->toBe($unknown->status())
            ->and($known->getContent())->toBe($unknown->getContent())
            ->and($headers($known))->toBe($headers($unknown));
        Mail::assertSentCount(2);
        $this->assertDatabaseMissing('users', ['email' => 'unknown@example.com']);
    });

    it('refuses anything but a plain email address', function (mixed $email): void {
        $this->postJson(EMAIL_CODES, ['email' => $email])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors(['email'], 'error.fields');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('email_codes', 0);
    })->with([
        'missing' => null,
        'not an address' => 'alex',
        'a list' => [['alex@example.com']],
        'too long' => str_repeat('a', 250).'@example.com',
        'a lookalike domain' => 'alex@exámple.com',
        'a lookalike name' => 'aléx@example.com',
        'two addresses' => 'alex@example.com,sam@example.com',
        'a line break' => "alex@example.com\nBcc: sam@example.com",
    ]);
});

describe('saved code', function (): void {
    beforeEach(fn () => Mail::fake());

    it('is hashed and lasts 10 minutes', function (): void {
        $this->freezeSecond();

        $this->postJson(EMAIL_CODES, ['email' => 'alex@example.com'])->assertAccepted();

        $saved = EmailCode::sole();
        $code = lastCodeSentTo('alex@example.com');
        expect($saved->code_hash)->not->toContain($code)
            ->not->toBe(hash('sha256', $code))
            ->and($saved->attempts)->toBe(0)
            ->and($saved->used_at)->toBeNull()
            ->and($saved->expires_at->equalTo(now()->addMinutes(10)))->toBeTrue();
    });

    it('has a different hash for each address', function (): void {
        $hash = fn (string $email): string => EmailCode::hashOf($email, '123456');

        expect($hash('alex@example.com'))->not->toBe($hash('sam@example.com'));
    });

    it('uses the address in lowercase', function (): void {
        $this->postJson(EMAIL_CODES, ['email' => ' Alex@Example.COM '])->assertAccepted();

        expect(EmailCode::sole()->email)->toBe('alex@example.com');
        Mail::assertSent(SignInCodeMail::class, fn (SignInCodeMail $mail): bool => $mail->hasTo('alex@example.com'));
    });

    it('replaces the previous one and starts again', function (): void {
        $this->postJson(EMAIL_CODES, ['email' => 'alex@example.com'])->assertAccepted();
        $first = EmailCode::sole();
        $first->update(['attempts' => 5, 'used_at' => now()]);

        $this->travel(31)->seconds();
        $this->postJson(EMAIL_CODES, ['email' => 'alex@example.com'])->assertAccepted();

        $second = EmailCode::sole();
        expect($second->code_hash)->not->toBe($first->code_hash)
            ->and($second->attempts)->toBe(0)
            ->and($second->used_at)->toBeNull()
            ->and($second->expires_at->isAfter($first->expires_at))->toBeTrue();
    });
});

describe('limits', function (): void {
    beforeEach(function (): void {
        Mail::fake();
        $this->freezeSecond();
    });

    it('allows one code every 30 seconds for an email', function (): void {
        requestCodeFromNewAddress('alex@example.com')->assertAccepted();

        requestCodeFromNewAddress('ALEX@example.com')
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After', 30);
        requestCodeFromNewAddress('sam@example.com')->assertAccepted();

        $this->travel(31)->seconds();
        requestCodeFromNewAddress('alex@example.com')->assertAccepted();
        Mail::assertSentCount(3);
    });

    it('allows 5 codes an hour for an email', function (): void {
        foreach (range(1, 5) as $request) {
            requestCodeFromNewAddress('alex@example.com')->assertAccepted();
            $this->travel(31)->seconds();
        }

        requestCodeFromNewAddress('alex@example.com')->assertTooManyRequests();

        $this->travel(1)->hour();
        requestCodeFromNewAddress('alex@example.com')->assertAccepted();
    });

    it('allows 10 codes a day for an email', function (): void {
        foreach (range(1, 10) as $request) {
            requestCodeFromNewAddress('alex@example.com')->assertAccepted();
            $this->travel(61)->minutes();
        }

        requestCodeFromNewAddress('alex@example.com')->assertTooManyRequests();

        $this->travel(1)->day();
        requestCodeFromNewAddress('alex@example.com')->assertAccepted();
    });

    it('allows 10 requests a minute and 30 an hour for an IP address', function (): void {
        $ask = fn (int $person): TestResponse => $this->postJson(EMAIL_CODES, ['email' => "person{$person}@example.com"]);

        foreach ([0, 10, 20] as $start) {
            foreach (range(1, 10) as $number) {
                $ask($start + $number)->assertAccepted();
            }
            $ask(100)->assertTooManyRequests();
            $this->travel(61)->seconds();
        }

        $ask(100)->assertTooManyRequests();
        $this->travel(1)->hour();
        $ask(100)->assertAccepted();
    });
});

describe('log', function (): void {
    beforeEach(function (): void {
        $this->code = null;
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            preg_match('/\b\d{6}\b/', (string) $event->message->getTextBody(), $match);
            $this->code = $match[0];
        });
    });

    it('has no code even with the log mailer', function (): void {
        config(['mail.default' => 'log']);

        $log = logWrittenDuring(fn () => $this->postJson(EMAIL_CODES, ['email' => 'alex@example.com'])->assertAccepted());

        expect($this->code)->toMatch('/^\d{6}$/')
            ->and($log)->not->toContain($this->code);
    });

    it('has the error but no code when sending fails', function (): void {
        ini_set('zend.exception_ignore_args', '0');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $log = logWrittenDuring(fn () => $this->postJson(EMAIL_CODES, ['email' => 'alex@example.com'])
            ->assertInternalServerError()
            ->assertJsonPath('error.code', 'server_error'));

        expect($this->code)->toMatch('/^\d{6}$/')
            ->and($log)->toContain('Connection could not be established')
            ->not->toContain($this->code);
    });
});

it('uses the smtp mailer when none is set', function (): void {
    $mailer = getenv('MAIL_MAILER');
    $restore = [$_ENV['MAIL_MAILER'] ?? null, $_SERVER['MAIL_MAILER'] ?? null];
    unset($_ENV['MAIL_MAILER'], $_SERVER['MAIL_MAILER']);
    putenv('MAIL_MAILER');

    try {
        $config = require config_path('mail.php');
    } finally {
        putenv("MAIL_MAILER={$mailer}");
        [$_ENV['MAIL_MAILER'], $_SERVER['MAIL_MAILER']] = $restore;
    }

    expect($config['default'])->toBe('smtp')
        ->and($config['mailers']['failover']['mailers'])->not->toContain('log');
});

it('writes the code in both versions of the email, and not in the subject', function (): void {
    $mail = new SignInCodeMail('012345');

    $mail->assertSeeInHtml('012345');
    $mail->assertSeeInText('012345');
    $mail->assertHasSubject('Your Turnlog sign-in code');
});
