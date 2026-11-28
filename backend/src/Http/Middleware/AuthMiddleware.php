<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exception\TokenExpiredException;
use App\Exception\TokenInvalidException;
use App\Exception\UnauthorizedException;
use App\Http\RequestAttributes;
use App\Repository\UserRepository;
use App\Security\JwtService;
use App\Support\RequestContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Authenticates a bearer access token (architecture 6.2).
 *
 * The token proves identity only. The user row is re-read on every request, so the
 * CURRENT role and active flag decide: a demoted admin loses access immediately and a
 * deactivated user is locked out without waiting for the 15 minute token to expire.
 * Every failure after a syntactically valid token is a 401 `token_invalid`, which is
 * what the SPA treats as "session is dead": it tries a refresh, which fails too, and signs out.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly UserRepository $users,
        private readonly RequestContext $context,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $this->bearerToken($request);

        try {
            $claims = $this->jwt->verify($token);
        } catch (TokenExpiredException $e) {
            throw new UnauthorizedException('token_expired', 'Access token has expired.', $e);
        } catch (TokenInvalidException $e) {
            throw new UnauthorizedException('token_invalid', 'Access token is invalid.', $e);
        }

        $user = $this->users->find($claims->userId);
        if ($user === null) {
            throw new UnauthorizedException('token_invalid', 'Access token is invalid.');
        }
        if (!$user->isActive) {
            throw new UnauthorizedException('token_invalid', 'Account is deactivated.');
        }
        // Whole-second comparison on purpose: iat is an integer, tokens_valid_after is stored without fractions.
        if ($user->tokensValidAfter !== null && $claims->issuedAt < $user->tokensValidAfter) {
            throw new UnauthorizedException('token_invalid', 'Session was revoked.');
        }

        $this->context->userId = $user->id;

        return $handler->handle(
            $request
                ->withAttribute(RequestAttributes::AUTH_USER, $user)
                ->withAttribute(RequestAttributes::AUTH_CLAIMS, $claims)
        );
    }

    private function bearerToken(ServerRequestInterface $request): string
    {
        $header = trim($request->getHeaderLine('Authorization'));

        // The scheme is case-insensitive (RFC 9110). A token is one non-empty run without whitespace.
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $matches) !== 1) {
            throw new UnauthorizedException('token_missing', 'Authentication is required.');
        }

        return $matches[1];
    }
}
