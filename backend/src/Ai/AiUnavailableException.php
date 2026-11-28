<?php

declare(strict_types=1);

namespace App\Ai;

use App\Exception\HttpException;
use Throwable;

/** 503 ai_unavailable: the AI provider failed, refused, timed out or returned something unusable. */
final class AiUnavailableException extends HttpException
{
    public function __construct(string $message = 'The AI service is currently unavailable.', ?Throwable $previous = null)
    {
        parent::__construct(503, 'ai_unavailable', $message, previous: $previous);
    }
}
