<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Mail\Mailer;
use App\Mail\MailMessage;
use RuntimeException;

/** Records outgoing mail instead of sending it. `failWith` makes the next sends throw, like a down SMTP server. */
final class FakeMailer implements Mailer
{
    /** @var list<MailMessage> */
    public array $sent = [];

    public ?RuntimeException $failWith = null;

    public function send(MailMessage $message): void
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }
        $this->sent[] = $message;
    }

    /** The reset token inside the link of the most recent message. */
    public function lastResetToken(): string
    {
        $last = end($this->sent);
        if (!$last instanceof MailMessage || preg_match('#/reset-password\?token=([0-9a-f]{64})#', $last->textBody, $matches) !== 1) {
            throw new RuntimeException('No reset e-mail with a token was sent.');
        }

        return $matches[1];
    }
}
