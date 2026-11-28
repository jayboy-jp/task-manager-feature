<?php

declare(strict_types=1);

namespace App\Mail;

/** Outgoing mail port. Implementations throw on delivery failure. */
interface Mailer
{
    public function send(MailMessage $message): void;
}
