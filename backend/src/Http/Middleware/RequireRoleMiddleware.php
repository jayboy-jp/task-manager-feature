<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Role;
use App\Exception\ForbiddenException;
use App\Http\RequestAttributes;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Route-level role gate, placed after AuthMiddleware. It compares the role of the
 * DATABASE user (not the token claim), so a role change applies to the next request.
 * Services check authorization again through TaskPolicy: a route that forgets this
 * middleware must not silently expose data.
 */
final class RequireRoleMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Role $role)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (RequestAttributes::user($request)->role !== $this->role) {
            throw new ForbiddenException('You do not have permission to perform this action.');
        }

        return $handler->handle($request);
    }
}
