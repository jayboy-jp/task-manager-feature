<?php

declare(strict_types=1);

namespace App\Bootstrap;

use App\Http\ErrorHandler;
use App\Http\Middleware\AccessLogMiddleware;
use App\Http\Middleware\BodyLimitMiddleware;
use App\Http\Middleware\ClientContextMiddleware;
use App\Http\Middleware\CorsMiddleware;
use App\Http\Middleware\JsonBodyMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\RequestArgsStrategy;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;

/** Assembles the Slim application: invocation strategy, middleware pipeline, routes. */
final class AppFactory
{
    /** @return App<ContainerInterface> */
    public static function create(ContainerInterface $container): App
    {
        $app = SlimAppFactory::createFromContainer($container);
        $app->getRouteCollector()->setDefaultInvocationStrategy(new RequestArgsStrategy());

        // Slim runs the LAST added middleware FIRST, so this list is the reverse of the execution order of
        // docs/architecture.md section 5.3 (RequestId runs first, routing last).
        $app->addRoutingMiddleware();
        $app->add(JsonBodyMiddleware::class);
        $app->add(ClientContextMiddleware::class);
        $app->add(BodyLimitMiddleware::class);
        // Errors are rendered by our handler only: no Slim HTML/JSON renderer, no trace, nothing logged twice.
        $app->addErrorMiddleware(false, false, false)
            ->setDefaultErrorHandler($container->get(ErrorHandler::class));
        $app->add(CorsMiddleware::class);
        $app->add(SecurityHeadersMiddleware::class);
        $app->add(AccessLogMiddleware::class);
        $app->add(RequestIdMiddleware::class);

        /** @var callable(App<ContainerInterface>): void $registerRoutes */
        $registerRoutes = require $container->get('app.base_path') . '/config/routes.php';
        $registerRoutes($app);

        return $app;
    }
}
