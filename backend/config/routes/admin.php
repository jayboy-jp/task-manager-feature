<?php

declare(strict_types=1);

use App\Http\Controller\AdminUserController;
use App\Http\Controller\AuditLogController;
use App\Http\Middleware\AuthMiddleware;
use Slim\Routing\RouteCollectorProxy;

// Administrator routes, registered inside the /api group (see config/routes.php).
return static function (RouteCollectorProxy $group): void {
    // Group callbacks must not be `static`: Slim binds them to the container.
    $group->group('/admin', function (RouteCollectorProxy $admin): void {
        // Literal path before the {id} route: otherwise "options" would be tried as an id
        // (the [0-9]+ constraint already prevents it, the order keeps the intent obvious).
        $admin->get('/users/options', [AdminUserController::class, 'options']);
        $admin->get('/users', [AdminUserController::class, 'index']);
        $admin->get('/users/{id:[0-9]+}', [AdminUserController::class, 'show']);
        $admin->patch('/users/{id:[0-9]+}', [AdminUserController::class, 'update']);
        $admin->get('/audit-logs', [AuditLogController::class, 'index']);
    })
        // Slim runs the most recently added middleware first, so these are listed in reverse:
        // authentication (401), then the role check (403), then the rate limit (429).
        ->add('middleware.rate_limit.global')
        ->add('middleware.role.admin')
        ->add(AuthMiddleware::class);
};
