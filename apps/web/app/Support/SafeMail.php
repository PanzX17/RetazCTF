<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends mail that carries a one-time token. The `log` mailer would write that token into the
 * application log, so it is only allowed in local development and tests.
 */
final class SafeMail
{
    public static function canSendTokens(): bool
    {
        if (config('mail.default') === 'log') {
            return app()->environment(['local', 'testing']);
        }

        return true;
    }

    public static function sendToken(string $to, Mailable $mail): bool
    {
        if (! self::canSendTokens()) {
            return false;
        }

        Mail::to($to)->send($mail);

        return true;
    }
}
