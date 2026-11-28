<?php

declare(strict_types=1);

namespace App\Http;

use App\Support\RequestContext;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The only place JSON envelopes are produced: {"data": ..., "meta": ...} on success and
 * {"error": {"code", "message", "fields"?, "request_id"}} on failure.
 */
final class Responder
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly RequestContext $context,
    ) {
    }

    /**
     * @param array<string, mixed> $meta omitted from the envelope when empty
     * @param array<string, string> $headers
     */
    public function data(mixed $data, array $meta = [], int $status = 200, array $headers = []): ResponseInterface
    {
        $envelope = ['data' => $data];
        if ($meta !== []) {
            $envelope['meta'] = $meta;
        }

        return $this->json($status, $envelope, $headers);
    }

    public function created(mixed $data, string $location): ResponseInterface
    {
        return $this->data($data, [], 201, ['Location' => $location]);
    }

    public function accepted(mixed $data): ResponseInterface
    {
        return $this->data($data, [], 202);
    }

    /** @param array<string, string> $headers */
    public function noContent(array $headers = []): ResponseInterface
    {
        return $this->withHeaders($this->responseFactory->createResponse(204), $headers);
    }

    /**
     * @param array<string, list<string>> $fields omitted from the envelope when empty
     * @param array<string, string> $headers
     */
    public function error(int $status, string $code, string $message, array $fields = [], array $headers = []): ResponseInterface
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }
        $error['request_id'] = $this->context->requestId;

        return $this->json($status, ['error' => $error], $headers);
    }

    /**
     * @param array<string, mixed> $envelope
     * @param array<string, string> $headers
     */
    private function json(int $status, array $envelope, array $headers): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($envelope, self::JSON_FLAGS));

        return $this->withHeaders($response, $headers);
    }

    /** @param array<string, string> $headers */
    private function withHeaders(ResponseInterface $response, array $headers): ResponseInterface
    {
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
