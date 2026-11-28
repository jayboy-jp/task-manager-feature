<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\User;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/** Names of the request attributes set by middleware, and the typed accessor for the authenticated user. */
final class RequestAttributes
{
    public const REQUEST_ID = 'request_id';
    public const AUTH_USER = 'auth_user';
    public const AUTH_CLAIMS = 'auth_claims';

    private function __construct()
    {
    }

    /**
     * @throws LogicException when the route is missing AuthMiddleware: that is a programming error (and
     *                        would otherwise silently expose a route), so it is a 500, not a 401.
     */
    public static function user(ServerRequestInterface $request): User
    {
        $user = $request->getAttribute(self::AUTH_USER);
        if (!$user instanceof User) {
            throw new LogicException('No authenticated user on the request: the route is missing AuthMiddleware.');
        }

        return $user;
    }
}
