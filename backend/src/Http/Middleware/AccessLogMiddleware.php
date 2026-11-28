<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\RequestContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * One INFO line per request. Deliberately minimal: no headers, no bodies and no query string (any of them
 * may carry credentials or personal data). request_id, user_id and ip come from the logger's processor.
 */
final class AccessLogMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly RequestContext $context,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $startedAt = hrtime(true);
        $response = $handler->handle($request);

        $this->logger->info('http.request', [
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
            'status' => $response->getStatusCode(),
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            // Repeated here (not only in "extra") so the access log line is self-contained.
            'request_id' => $this->context->requestId,
            'user_id' => $this->context->userId,
            'ip' => $this->context->ip,
        ]);

        return $response;
    }
}
