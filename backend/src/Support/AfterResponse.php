<?php

declare(strict_types=1);

namespace App\Support;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Work that must happen after the response has reached the client, so that its duration (an SMTP round trip)
 * cannot be measured from outside. The password reset e-mail is the one user: sending it inline would make
 * "this address has an account" visible as a slower answer.
 *
 * public/index.php calls run() once the response is emitted. Under PHP-FPM, fastcgi_finish_request() closes
 * the client connection first; elsewhere (php -S, CLI) the work simply runs after the output was written.
 * A failing task is logged and never reaches the client: the response was already sent.
 */
final class AfterResponse
{
    /** @var list<callable(): void> */
    private array $tasks = [];

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /** @param callable(): void $task */
    public function defer(callable $task): void
    {
        $this->tasks[] = $task;
    }

    public function run(): void
    {
        if ($this->tasks === []) {
            return;
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $tasks = $this->tasks;
        $this->tasks = [];
        foreach ($tasks as $task) {
            try {
                $task();
            } catch (Throwable $e) {
                $this->logger->error('after_response.failed', ['exception' => $e]);
            }
        }
    }
}
