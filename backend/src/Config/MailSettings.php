<?php

declare(strict_types=1);

namespace App\Config;

final readonly class MailSettings
{
    /** @param string $encryption none, tls (STARTTLS) or ssl */
    public function __construct(
        public ?string $host,
        public int $port,
        public ?string $username,
        #[\SensitiveParameter]
        public ?string $password,
        public string $encryption,
        public string $fromAddress,
        public string $fromName,
    ) {
    }

    /** An empty MAIL_HOST means mail is switched off. */
    public function isEnabled(): bool
    {
        return $this->host !== null;
    }
}
