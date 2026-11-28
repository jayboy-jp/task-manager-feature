<?php

declare(strict_types=1);

namespace App\Exception;

/** 404 not_found. Also used for resources the caller may not know exist. */
final class NotFoundException extends HttpException
{
    public function __construct(string $message = 'Resource not found.')
    {
        parent::__construct(404, 'not_found', $message);
    }
}
