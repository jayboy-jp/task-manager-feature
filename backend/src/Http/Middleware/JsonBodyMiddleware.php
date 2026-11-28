<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exception\BadRequestException;
use App\Exception\UnsupportedMediaTypeException;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Parses JSON request bodies. For POST, PUT and PATCH the parsed body is always an array: an empty body is
 * `[]`, so controllers never branch on null. A non-empty body must be declared as application/json (415) and
 * must be a JSON object (400 malformed_json): a bare string, number or list is never a valid payload here.
 */
final class JsonBodyMiddleware implements MiddlewareInterface
{
    private const METHODS = ['POST', 'PUT', 'PATCH'];
    private const MAX_DEPTH = 16;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!in_array($request->getMethod(), self::METHODS, true)) {
            return $handler->handle($request);
        }

        $raw = trim((string) $request->getBody());
        if ($raw === '') {
            return $handler->handle($request->withParsedBody([]));
        }

        if ($this->mediaType($request) !== 'application/json') {
            throw new UnsupportedMediaTypeException();
        }

        try {
            $decoded = json_decode($raw, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BadRequestException('malformed_json', 'The request body is not valid JSON.');
        }

        // `{}` and `[]` both decode to an empty array: only the first character tells an object from a list.
        if (!is_array($decoded) || $raw[0] !== '{') {
            throw new BadRequestException('malformed_json', 'The request body must be a JSON object.');
        }

        return $handler->handle($request->withParsedBody($decoded));
    }

    /** The media type without parameters such as `; charset=utf-8`, lower-cased. */
    private function mediaType(ServerRequestInterface $request): string
    {
        return strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
    }
}
