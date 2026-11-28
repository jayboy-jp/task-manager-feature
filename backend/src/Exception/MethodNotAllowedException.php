<?php

declare(strict_types=1);

namespace App\Exception;

/** 405 method_not_allowed with the Allow header. */
final class MethodNotAllowedException extends HttpException
{
    /** @param list<string> $allowedMethods */
    public function __construct(array $allowedMethods)
    {
        parent::__construct(405, 'method_not_allowed', 'Method not allowed.', headers: ['Allow' => implode(', ', $allowedMethods)]);
    }
}
