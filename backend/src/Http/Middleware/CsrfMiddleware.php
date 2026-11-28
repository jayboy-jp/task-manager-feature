<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Config\AppSettings;
use App\Config\HttpSettings;
use App\Exception\ForbiddenException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * CSRF defence for the two endpoints that are authenticated by a cookie (refresh and logout). Bearer
 * endpoints need none: a foreign page cannot set the Authorization header.
 *
 *  1. `X-Requested-With: XMLHttpRequest` is required. A cross-site page cannot add a custom header without a
 *     CORS preflight, which this API only grants to the configured origins.
 *  2. When the browser sends an `Origin`, it must be this application, a configured origin, or the host the
 *     request was addressed to (so http://127.0.0.1:8080 works as well as http://localhost:8080). A request
 *     without an Origin comes from a non-browser client, which the header check above is enough for.
 * The cookie is also SameSite=Strict, so this is the second layer.
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    private const REQUIRED_HEADER_VALUE = 'XMLHttpRequest';

    public function __construct(
        private readonly AppSettings $app,
        private readonly HttpSettings $http,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getHeaderLine('X-Requested-With') !== self::REQUIRED_HEADER_VALUE) {
            throw $this->refused('Missing X-Requested-With header.');
        }

        $origin = $request->getHeaderLine('Origin');
        if ($origin !== '' && !$this->isAcceptable($origin, $request->getHeaderLine('Host'))) {
            throw $this->refused('Request origin is not allowed.');
        }

        return $handler->handle($request);
    }

    private function isAcceptable(string $origin, string $host): bool
    {
        $origin = strtolower($origin);
        if ($origin === strtolower($this->app->url) || in_array($origin, array_map('strtolower', $this->http->corsAllowedOrigins), true)) {
            return true;
        }

        // Same origin as the Host the request was sent to: compare "host:port" of the Origin with the Host header.
        $authority = preg_match('#^https?://([^/]+)$#', $origin, $matches) === 1 ? $matches[1] : null;

        return $authority !== null && $host !== '' && $authority === strtolower($host);
    }

    private function refused(string $message): ForbiddenException
    {
        return new ForbiddenException($message, 'csrf_failed');
    }
}
