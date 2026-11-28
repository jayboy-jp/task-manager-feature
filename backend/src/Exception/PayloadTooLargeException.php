<?php

declare(strict_types=1);

namespace App\Exception;

/** 413 payload_too_large. */
final class PayloadTooLargeException extends HttpException
{
    public function __construct(int $maxBytes)
    {
        parent::__construct(413, 'payload_too_large', sprintf('The request body must not exceed %d bytes.', $maxBytes));
    }
}
