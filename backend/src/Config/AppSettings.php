<?php

declare(strict_types=1);

namespace App\Config;

final readonly class AppSettings
{
    /** @param string $url public origin without a trailing slash */
    public function __construct(
        public Environment $environment,
        public bool $debug,
        public string $url,
        public string $version,
    ) {
    }

    public function isProduction(): bool
    {
        return $this->environment === Environment::Production;
    }

    /** Cookies get the Secure attribute (and responses HSTS) only when the site is served over HTTPS. */
    public function secureCookies(): bool
    {
        return str_starts_with($this->url, 'https://');
    }
}
