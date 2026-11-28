<?php

declare(strict_types=1);

namespace App\Exception;

/** 415 unsupported_media_type. */
final class UnsupportedMediaTypeException extends HttpException
{
    public function __construct()
    {
        parent::__construct(415, 'unsupported_media_type', 'Content-Type must be application/json.');
    }
}
