<?php

declare(strict_types=1);

namespace App\Exception;

/** 429 too_many_requests with Retry-After (seconds). */
final class TooManyRequestsException extends HttpException
{
    public function __construct(int $retryAfter)
    {
        parent::__construct(
            429,
            'too_many_requests',
            'Too many requests. Please try again later.',
            headers: ['Retry-After' => (string) max(1, $retryAfter)],
        );
    }
}
