<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\RequestContext;
use App\Support\Time;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Fills the request context with what the client says about itself. The address is REMOTE_ADDR only:
 * X-Forwarded-For is client-controlled and would let anyone dodge the per-IP rate limits. Behind a proxy
 * that terminates connections, trust it explicitly at the proxy and not here.
 */
final class ClientContextMiddleware implements MiddlewareInterface
{
    private const USER_AGENT_MAX_LENGTH = 255;

    public function __construct(private readonly RequestContext $context)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $this->context->ip = is_string($ip) && $ip !== '' ? $ip : null;

        $userAgent = $request->getHeaderLine('User-Agent');
        $this->context->userAgent = $userAgent === '' ? null : mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH);

        $this->context->timezone = $this->timezone($request->getHeaderLine('X-Timezone'));

        return $handler->handle($request);
    }

    /** Only IANA identifiers count (Asia/Kolkata); anything else, including offsets and abbreviations, means UTC. */
    private function timezone(string $name): DateTimeZone
    {
        return Time::clientZone($name) ?? new DateTimeZone('UTC');
    }
}
