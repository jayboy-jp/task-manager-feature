<?php

declare(strict_types=1);

namespace App\Exception;

/** 400: malformed_json, invalid_query (with fields) or invalid_reset_token. */
final class BadRequestException extends HttpException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(string $errorCode, string $message, array $fields = [])
    {
        parent::__construct(400, $errorCode, $message, $fields);
    }
}
