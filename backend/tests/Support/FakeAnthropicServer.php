<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * A tiny stand-in for the Anthropic API: a PHP built-in server that records the requests it gets and answers with
 * the scenario set by the test. The SDK is pointed at it through its base URL, so the real client code runs end to
 * end (serialisation, headers, error mapping) without a network or a key.
 */
final class FakeAnthropicServer
{
    /** @var resource|null */
    private $process;
    private string $dir;
    private int $port;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/fake-anthropic-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->respondWith(200, '{}');
        $this->port = self::freePort();

        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, __DIR__ . '/fake_anthropic_router.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['FAKE_ANTHROPIC_DIR' => $this->dir],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the fake Anthropic server.');
        }
        $this->process = $process;
        $this->waitUntilListening();
    }

    public function __destruct()
    {
        $this->stop();
    }

    public function baseUrl(): string
    {
        return 'http://127.0.0.1:' . $this->port;
    }

    /** @param float $delaySeconds how long to hold the answer back (for timeout tests) */
    public function respondWith(int $status, string $body, float $delaySeconds = 0.0): void
    {
        file_put_contents($this->dir . '/scenario.json', json_encode(['status' => $status, 'body' => $body, 'delay' => $delaySeconds], JSON_THROW_ON_ERROR));
    }

    /** A successful Messages API answer whose single text block is $text. */
    public function respondWithText(string $text, string $stopReason = 'end_turn'): void
    {
        $this->respondWith(200, json_encode([
            'id' => 'msg_fake_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $stopReason === 'refusal' ? [] : [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 20],
        ], JSON_THROW_ON_ERROR));
    }

    /** @return list<array{method: string, uri: string, headers: array<string, string>, body: string}> */
    public function requests(): array
    {
        $file = $this->dir . '/requests.jsonl';
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        /** @var list<array{method: string, uri: string, headers: array<string, string>, body: string}> $requests */
        $requests = array_map(static fn (string $line): mixed => json_decode($line, true, flags: JSON_THROW_ON_ERROR), $lines === false ? [] : $lines);

        return $requests;
    }

    /** @return array<string, mixed> the JSON body of the first recorded request */
    public function firstRequestBody(): array
    {
        $request = $this->requests()[0] ?? throw new RuntimeException('The fake server received no request.');

        return json_decode($request['body'], true, flags: JSON_THROW_ON_ERROR);
    }

    public function stop(): void
    {
        if ($this->process !== null) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException('No free port: ' . $error);
        }
        $port = (int) substr((string) stream_socket_get_name($socket, false), (int) strrpos((string) stream_socket_get_name($socket, false), ':') + 1);
        fclose($socket);

        return $port;
    }

    private function waitUntilListening(): void
    {
        for ($i = 0; $i < 50; ++$i) {
            $connection = @fsockopen('127.0.0.1', $this->port, $errno, $error, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(100_000);
        }
        throw new RuntimeException('The fake Anthropic server did not start.');
    }
}
