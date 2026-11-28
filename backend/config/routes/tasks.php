<?php

declare(strict_types=1);

use App\Http\Controller\TaskController;
use App\Http\Controller\TaskStatsController;
use App\Http\Middleware\AuthMiddleware;
use Slim\Routing\RouteCollectorProxy;

// Task routes, registered inside the /api group (see config/routes.php).
return static function (RouteCollectorProxy $group): void {
    // Group callbacks must not be `static`: Slim binds them to the container.
    $group->group('/tasks', function (RouteCollectorProxy $tasks): void {
        $tasks->get('', [TaskController::class, 'index']);
        $tasks->post('', [TaskController::class, 'store']);
        // The literal path comes before {id}: "stats" must never be read as a task id (the [0-9]+ constraint
        // already guarantees it, the order keeps the intent obvious).
        $tasks->get('/stats', [TaskStatsController::class, 'show']);
        $tasks->get('/{id:[0-9]+}', [TaskController::class, 'show']);
        $tasks->put('/{id:[0-9]+}', [TaskController::class, 'replace']);
        $tasks->patch('/{id:[0-9]+}', [TaskController::class, 'update']);
        $tasks->delete('/{id:[0-9]+}', [TaskController::class, 'destroy']);
    })
        // Slim runs the most recently added middleware first: authentication (401), then the rate limit (429).
        ->add('middleware.rate_limit.global')
        ->add(AuthMiddleware::class);
};
