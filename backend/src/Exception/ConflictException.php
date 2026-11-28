<?php

declare(strict_types=1);

namespace App\Exception;

/** 409: email_taken (with fields.email), cannot_modify_self or last_admin_protected. */
final class ConflictException extends HttpException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(string $errorCode, string $message, array $fields = [])
    {
        parent::__construct(409, $errorCode, $message, $fields);
    }
}
