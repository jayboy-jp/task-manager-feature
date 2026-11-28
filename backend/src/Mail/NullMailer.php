<?php

declare(strict_types=1);

namespace App\Mail;

use Psr\Log\LoggerInterface;

/**
 * Used when MAIL_HOST is empty. It discards the message and says so in the log, without the message itself:
 * a reset e-mail contains a live token.
 */
final class NullMailer implements Mailer
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function send(MailMessage $message): void
    {
        $this->logger->warning('mail.disabled: MAIL_HOST is empty, an outgoing e-mail was discarded.');
    }
}
