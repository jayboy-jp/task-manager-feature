<?php

declare(strict_types=1);

use App\Http\Controller\HealthController;
use Slim\Routing\RouteCollectorProxy;

return static function (RouteCollectorProxy $group): void {
    // Deliberately outside every rate limiter: orchestrators poll it every few seconds.
    $group->get('/health', [HealthController::class, 'show']);
};
