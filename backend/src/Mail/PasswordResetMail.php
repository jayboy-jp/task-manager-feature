<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\AppSettings;
use App\Config\PasswordSettings;

/** Builds the reset e-mail: plain text first, minimal HTML for clients that want it. */
final class PasswordResetMail
{
    public function __construct(
        private readonly AppSettings $app,
        private readonly PasswordSettings $passwords,
    ) {
    }

    public function build(string $to, string $name, string $token): MailMessage
    {
        $link = $this->app->url . '/reset-password?token=' . rawurlencode($token);
        $minutes = intdiv($this->passwords->resetTtlSeconds, 60);

        $text = "Hello {$name},\n\n"
            . "Someone asked to reset the password of your Task Manager account.\n"
            . "Open this link to choose a new one (it is valid for {$minutes} minutes and works once):\n\n"
            . "{$link}\n\n"
            . "If you did not ask for this, you can ignore this e-mail: your password has not changed.\n";

        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeLink = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = "<p>Hello {$safeName},</p>"
            . '<p>Someone asked to reset the password of your Task Manager account.</p>'
            . "<p><a href=\"{$safeLink}\">Choose a new password</a><br>"
            . "The link is valid for {$minutes} minutes and works once.</p>"
            . '<p>If you did not ask for this, you can ignore this e-mail: your password has not changed.</p>';

        return new MailMessage($to, 'Reset your Task Manager password', $text, $html);
    }
}
