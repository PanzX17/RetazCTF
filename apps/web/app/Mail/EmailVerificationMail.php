<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One-time email verification link. Never queued or logged: the link carries the raw token.
 */
class EmailVerificationMail extends Mailable
{
    public function __construct(public readonly string $url, public readonly int $validMinutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verifikasi email akun '.config('identitas.nama'));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.verify-email');
    }
}
