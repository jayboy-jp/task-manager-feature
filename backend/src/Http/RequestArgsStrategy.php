<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Interfaces\InvocationStrategyInterface;

/**
 * Calls a controller as `$controller($request, $routeArguments)`.
 *
 * Slim's default strategy passes a pre-built response and the route arguments as separate parameters;
 * controllers here build their own response through Responder, so they never need the empty one.
 */
final class RequestArgsStrategy implements InvocationStrategyInterface
{
    /** @param array<string, string> $routeArguments */
    public function __invoke(
        callable $callable,
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $routeArguments,
    ): ResponseInterface {
        $result = $callable($request, $routeArguments);
        assert($result instanceof ResponseInterface);

        return $result;
    }
}
