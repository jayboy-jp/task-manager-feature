<?php

declare(strict_types=1);

namespace App\Ai;

/** A validated smart-add request. `today` (Y-m-d) is the viewer's calendar day, resolved by AiService. */
final readonly class ParseTaskRequest
{
    public function __construct(
        public string $text,
        public string $today,
        public string $timezone,
    ) {
    }
}
