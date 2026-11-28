<?php

declare(strict_types=1);

use App\Http\Controller\AiController;
use App\Http\Middleware\AuthMiddleware;
use Slim\Routing\RouteCollectorProxy;

// AI routes, registered inside the /api group (see config/routes.php).
return static function (RouteCollectorProxy $group): void {
    // Group callbacks must not be `static`: Slim binds them to the container.
    $group->group('/ai', function (RouteCollectorProxy $ai): void {
        $ai->get('/status', [AiController::class, 'status']);
        // These two cost money: they add the per-user AI limit after the group's authentication and global limit.
        $ai->post('/parse-task', [AiController::class, 'parseTask'])->add('middleware.rate_limit.ai');
        $ai->post('/suggest', [AiController::class, 'suggest'])->add('middleware.rate_limit.ai');
    })
        ->add('middleware.rate_limit.global')
        ->add(AuthMiddleware::class);
};
