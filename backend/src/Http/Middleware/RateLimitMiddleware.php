<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exception\TooManyRequestsException;
use App\Security\RateLimiter;
use App\Security\RateLimitPolicy;
use App\Support\RequestContext;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Applies one RateLimitPolicy to a route group. Instances are registered in the container
 * (`middleware.rate_limit.*`) so routes can reference them by name. A refused request
 * leaves as 429 with Retry-After through the shared TooManyRequestsException.
 */
final class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly RateLimitPolicy $policy,
        private readonly RateLimitSubject $subject,
        private readonly RequestContext $context,
    ) {
    }

    /** @throws TooManyRequestsException */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->limiter->enforce($this->policy, $this->subject());

        return $handler->handle($request);
    }

    private function subject(): string
    {
        // AuthMiddleware sets the user id in the context before the limiter runs on authenticated routes.
        return match ($this->subject) {
            RateLimitSubject::Ip => 'ip:' . $this->context->ip,
            RateLimitSubject::User => 'user:' . ($this->context->userId ?? throw new LogicException('A per-user rate limit needs AuthMiddleware before it.')),
            RateLimitSubject::UserOrIp => $this->context->userId !== null ? 'user:' . $this->context->userId : 'ip:' . $this->context->ip,
        };
    }
}
