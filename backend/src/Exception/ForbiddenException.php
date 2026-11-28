<?php

declare(strict_types=1);

namespace App\Exception;

/** 403: forbidden (default), csrf_failed or account_disabled. */
final class ForbiddenException extends HttpException
{
    public function __construct(string $message, string $errorCode = 'forbidden')
    {
        parent::__construct(403, $errorCode, $message);
    }
}
