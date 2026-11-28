<?php

declare(strict_types=1);

namespace App\Exception;

/** 422 validation_failed with the per-field messages. */
final class ValidationException extends HttpException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(array $fields, string $message = 'The request body is invalid.')
    {
        parent::__construct(422, 'validation_failed', $message, $fields);
    }
}
