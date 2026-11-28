<?php

declare(strict_types=1);

use App\Bootstrap\AppFactory;
use App\Bootstrap\ContainerFactory;
use App\Support\AfterResponse;

require __DIR__ . '/../vendor/autoload.php';

try {
    $container = ContainerFactory::create(dirname(__DIR__));
    $app = AppFactory::create($container);
} catch (Throwable $e) {
    // The application cannot start (typically a configuration error). The reason goes to the log, the client
    // only learns that the service is broken.
    error_log(sprintf('Boot failure: %s: %s', $e::class, $e->getMessage()));
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":{"code":"internal_error","message":"An unexpected error occurred."}}';

    return;
}

$app->run();

// Work deferred until the client has its response (the password reset e-mail).
$container->get(AfterResponse::class)->run();
