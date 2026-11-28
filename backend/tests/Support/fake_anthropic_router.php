<?php

declare(strict_types=1);

// Router script of the fake Anthropic API (see FakeAnthropicServer): records every request and answers with the
// scenario the test wrote. Runs under `php -S`, one request at a time.

$dir = getenv('FAKE_ANTHROPIC_DIR');
if (!is_string($dir) || $dir === '') {
    http_response_code(500);
    return;
}

$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = $value;
}
file_put_contents($dir . '/requests.jsonl', json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
], JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);

$scenario = json_decode((string) file_get_contents($dir . '/scenario.json'), true, flags: JSON_THROW_ON_ERROR);

if (($scenario['delay'] ?? 0) > 0) {
    usleep((int) ($scenario['delay'] * 1_000_000));
}
http_response_code($scenario['status']);
header('Content-Type: application/json');
header('request-id: req_fake_123');
echo $scenario['body'];
