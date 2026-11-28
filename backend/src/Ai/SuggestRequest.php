<?php

declare(strict_types=1);

namespace App\Ai;

/** A validated "suggest priority and category" request. */
final readonly class SuggestRequest
{
    public function __construct(
        public string $title,
        public ?string $description,
    ) {
    }
}
