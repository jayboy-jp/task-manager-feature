<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Config\HttpSettings;
use App\Exception\PayloadTooLargeException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 413 when the body exceeds REQUEST_MAX_BODY_BYTES. The Content-Length header is checked first (cheap), but it
 * can be absent (chunked) or wrong, so at most limit + 1 bytes of the real body are read as well. The bytes
 * read are put back as the request body: later middleware never sees a half-consumed stream.
 */
final class BodyLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly HttpSettings $settings,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $limit = $this->settings->maxBodyBytes;

        $declared = $request->getHeaderLine('Content-Length');
        if ($declared !== '' && ctype_digit($declared) && (int) $declared > $limit) {
            throw new PayloadTooLargeException($limit);
        }

        $body = $request->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $content = $body->read($limit + 1);
        if (strlen($content) > $limit) {
            throw new PayloadTooLargeException($limit);
        }

        return $handler->handle($request->withBody($this->streamFactory->createStream($content)));
    }
}
