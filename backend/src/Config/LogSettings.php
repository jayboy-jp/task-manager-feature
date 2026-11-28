<?php

declare(strict_types=1);

namespace App\Config;

final readonly class LogSettings
{
    public const FORMAT_LINE = 'line';
    public const FORMAT_JSON = 'json';

    /** @param string $format one of the FORMAT_* constants (validated by Settings) */
    public function __construct(
        public string $level,
        public string $format,
    ) {
    }
}
