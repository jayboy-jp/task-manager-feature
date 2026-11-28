<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Config\HttpSettings;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * CORS for the origins listed in CORS_ALLOWED_ORIGINS (the Vite dev server, Swagger UI). Credentials are
 * allowed, so the exact origin is echoed and `*` is never used. A request without an Origin header, or from an
 * origin that is not listed, passes through untouched and the browser enforces the same-origin policy.
 * It sits outside the error middleware so error responses carry the CORS headers as well.
 */
final class CorsMiddleware implements MiddlewareInterface
{
    private const METHODS = 'GET, POST, PUT, PATCH, DELETE, OPTIONS';
    private const ALLOWED_HEADERS = 'Authorization, Content-Type, X-Requested-With, X-Timezone, X-Request-Id';
    private const EXPOSED_HEADERS = 'Location, Retry-After, X-Request-Id';
    private const MAX_AGE_SECONDS = '600';

    public function __construct(
        private readonly HttpSettings $settings,
        private readonly ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '' || !in_array($origin, $this->settings->corsAllowedOrigins, true)) {
            return $handler->handle($request);
        }

        $isPreflight = $request->getMethod() === 'OPTIONS' && $request->hasHeader('Access-Control-Request-Method');
        $response = $isPreflight
            ? $this->responseFactory->createResponse(204)
                ->withHeader('Access-Control-Allow-Methods', self::METHODS)
                ->withHeader('Access-Control-Allow-Headers', self::ALLOWED_HEADERS)
                ->withHeader('Access-Control-Max-Age', self::MAX_AGE_SECONDS)
            : $handler->handle($request)->withHeader('Access-Control-Expose-Headers', self::EXPOSED_HEADERS);

        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withAddedHeader('Vary', 'Origin');
    }
}
