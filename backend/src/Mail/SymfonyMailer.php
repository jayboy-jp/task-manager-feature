<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\MailSettings;
use Symfony\Component\Mailer\Mailer as SymfonyMailerComponent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** SMTP delivery (Mailpit in development) through symfony/mailer. */
final class SymfonyMailer implements Mailer
{
    private ?MailerInterface $mailer = null;

    public function __construct(private readonly MailSettings $settings)
    {
    }

    public function send(MailMessage $message): void
    {
        $email = (new Email())
            ->from(new Address($this->settings->fromAddress, $this->settings->fromName))
            ->to($message->to)
            ->subject($message->subject)
            ->text($message->textBody)
            ->html($message->htmlBody);

        $this->mailer()->send($email);
    }

    /** Built on first use so that merely constructing the container never opens an SMTP connection. */
    private function mailer(): MailerInterface
    {
        return $this->mailer ??= new SymfonyMailerComponent(Transport::fromDsn($this->dsn($this->settings)));
    }

    /**
     * `ssl` is implicit TLS (smtps). `tls` is STARTTLS, which the transport negotiates by itself when the
     * server offers it. `none` must never upgrade, because Mailpit and friends do not speak TLS.
     */
    public function dsn(MailSettings $settings): string
    {
        $credentials = $settings->username !== null && $settings->username !== ''
            ? rawurlencode($settings->username) . ':' . rawurlencode((string) $settings->password) . '@'
            : '';
        $scheme = $settings->encryption === 'ssl' ? 'smtps' : 'smtp';
        $query = $settings->encryption === 'none' ? '?auto_tls=false' : '';

        return sprintf('%s://%s%s:%d%s', $scheme, $credentials, (string) $settings->host, $settings->port, $query);
    }
}
