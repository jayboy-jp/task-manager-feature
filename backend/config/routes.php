<?php

declare(strict_types=1);

use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

// Registers every module's routes inside the /api group. One file per module keeps parallel work on
// auth, tasks, AI and admin from touching the same lines. The order is fixed (not a glob) so that route
// registration, and therefore matching, is deterministic.
/** @param App<ContainerInterface> $app */
return static function (App $app): void {
    // Not `static`: Slim binds group closures to the container and cannot bind a static one.
    $app->group('/api', function (RouteCollectorProxy $group): void {
        foreach (['system', 'auth', 'tasks', 'ai', 'admin'] as $module) {
            /** @var callable(RouteCollectorProxy<ContainerInterface>): void $register */
            $register = require __DIR__ . '/routes/' . $module . '.php';
            $register($group);
        }
    });
};
