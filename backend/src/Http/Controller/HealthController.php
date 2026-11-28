<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Config\AppSettings;
use App\Exception\ServiceUnavailableException;
use App\Http\Responder;
use App\Support\Time;
use PDO;
use PDOException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Liveness plus a database ping. Used by the Docker healthcheck and by load balancers. */
final class HealthController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AppSettings $app,
        private readonly ClockInterface $clock,
        private readonly Responder $responder,
    ) {
    }

    /** @param array<string, string> $args */
    public function show(ServerRequestInterface $request, array $args): ResponseInterface
    {
        try {
            $this->pdo->query('SELECT 1');
        } catch (PDOException $e) {
            throw new ServiceUnavailableException(previous: $e);
        }

        return $this->responder->data([
            'status' => 'ok',
            'version' => $this->app->version,
            'time' => Time::toIso($this->clock->now()),
            'checks' => ['database' => 'ok'],
        ]);
    }
}
