<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;
use Throwable;

/**
 * Base of every exception that maps to an HTTP error response (docs/architecture.md, section 5.6).
 * Services throw them directly, controllers never catch them, App\Http\ErrorHandler renders them.
 * The message is shown to the client, so it must never contain internals.
 */
abstract class HttpException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $fields per-field messages (validation errors)
     * @param array<string, string> $headers extra response headers (Retry-After, WWW-Authenticate, ...)
     */
    public function __construct(
        private readonly int $status,
        private readonly string $errorCode,
        string $message,
        private readonly array $fields = [],
        private readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** Stable machine-readable identifier (the `error.code` of the response). */
    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, list<string>> */
    public function fields(): array
    {
        return $this->fields;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }
}
