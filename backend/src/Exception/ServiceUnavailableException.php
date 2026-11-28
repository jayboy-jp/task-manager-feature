<?php

declare(strict_types=1);

namespace App\Exception;

use Throwable;

/** 503: service_unavailable (default) or ai_unavailable. */
final class ServiceUnavailableException extends HttpException
{
    public function __construct(
        string $message = 'The service is temporarily unavailable.',
        string $errorCode = 'service_unavailable',
        ?Throwable $previous = null,
    ) {
        parent::__construct(503, $errorCode, $message, previous: $previous);
    }
}
