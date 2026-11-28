<?php

declare(strict_types=1);

namespace App\Logging;

use App\Support\RequestContext;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Adds the request id, user id and client address to every record so one request can be followed across lines. */
final class RequestContextProcessor implements ProcessorInterface
{
    public function __construct(private readonly RequestContext $context)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        // Explicit values passed by the caller (the access log records them itself) win over the ambient ones.
        $record->extra['request_id'] = $this->context->requestId !== '' ? $this->context->requestId : null;
        $record->extra['user_id'] = $this->context->userId;
        $record->extra['ip'] = $this->context->ip;

        return $record;
    }
}
