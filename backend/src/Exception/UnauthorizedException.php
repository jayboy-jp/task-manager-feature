<?php

declare(strict_types=1);

namespace App\Exception;

use Throwable;

/** 401: token_missing, token_invalid, token_expired or invalid_credentials. */
final class UnauthorizedException extends HttpException
{
    private const REALM = 'task-manager-api';

    public function __construct(string $errorCode, string $message, ?Throwable $previous = null)
    {
        $challenge = sprintf('Bearer realm="%s"', self::REALM);
        if ($errorCode === 'token_invalid' || $errorCode === 'token_expired') {
            $challenge .= ', error="invalid_token"';
        }

        parent::__construct(401, $errorCode, $message, headers: ['WWW-Authenticate' => $challenge], previous: $previous);
    }
}
