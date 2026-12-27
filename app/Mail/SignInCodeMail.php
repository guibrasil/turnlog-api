<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

class SignInCodeMail extends Mailable
{
    public function __construct(#[SensitiveParameter] private readonly string $code) {}

    public function code(): string
    {
        return $this->code;
    }

    /** The subject has no code, because it can show on a locked phone. */
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Turnlog sign-in code');
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.sign-in-code',
            text: 'mail.sign-in-code-text',
            with: ['code' => $this->code],
        );
    }
}
