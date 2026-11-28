<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\RequestAttributes;
use App\Support\RequestContext;
use App\Support\TokenGenerator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Outermost middleware: every response, including errors raised by later middleware, carries X-Request-Id.
 * A client-supplied id is kept only when it is a harmless token, so it cannot inject into logs or headers.
 */
final class RequestIdMiddleware implements MiddlewareInterface
{
    public const HEADER = 'X-Request-Id';
    private const CLIENT_ID_PATTERN = '/^[A-Za-z0-9._-]{8,64}$/';

    public function __construct(
        private readonly RequestContext $context,
        private readonly TokenGenerator $tokens,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $supplied = $request->getHeaderLine(self::HEADER);
        $requestId = preg_match(self::CLIENT_ID_PATTERN, $supplied) === 1 ? $supplied : $this->tokens->requestId();

        $this->context->requestId = $requestId;

        return $handler->handle($request->withAttribute(RequestAttributes::REQUEST_ID, $requestId))
            ->withHeader(self::HEADER, $requestId);
    }
}
