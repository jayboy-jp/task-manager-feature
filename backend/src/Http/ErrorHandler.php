<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\HttpException;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Interfaces\ErrorHandlerInterface;
use Throwable;

/**
 * Turns every Throwable into the JSON error envelope (docs/architecture.md, section 5.6).
 *
 * The response never contains a trace, SQL, a class name or a file path, in any environment: unexpected
 * failures get a generic message and the full exception goes to the log, correlated by request_id.
 */
final class ErrorHandler implements ErrorHandlerInterface
{
    /** MySQL client errors meaning "cannot reach the server": 2002 refused/unresolvable, 2006 gone away, 2013 lost. */
    private const CONNECTION_FAILURE = '/SQLSTATE\[HY000\] \[(2002|2006|2013)\]/';

    public function __construct(
        private readonly Responder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        if ($exception instanceof HttpException) {
            if ($exception->status() >= 500) {
                $this->logger->error('http.error', ['exception' => $exception]);
            }

            return $this->responder->error(
                $exception->status(),
                $exception->errorCode(),
                $exception->getMessage(),
                $exception->fields(),
                $exception->headers(),
            );
        }

        // Slim's own routing exceptions.
        if ($exception instanceof HttpNotFoundException) {
            return $this->responder->error(404, 'not_found', 'Resource not found.');
        }
        if ($exception instanceof HttpMethodNotAllowedException) {
            return $this->responder->error(
                405,
                'method_not_allowed',
                'Method not allowed.',
                headers: ['Allow' => implode(', ', $exception->getAllowedMethods())],
            );
        }

        if ($exception instanceof PDOException && preg_match(self::CONNECTION_FAILURE, $exception->getMessage()) === 1) {
            $this->logger->error('database.unreachable', ['exception' => $exception]);

            return $this->responder->error(503, 'service_unavailable', 'The service is temporarily unavailable.');
        }

        $this->logger->error('http.unhandled', ['exception' => $exception]);

        return $this->responder->error(500, 'internal_error', 'An unexpected error occurred.');
    }
}
