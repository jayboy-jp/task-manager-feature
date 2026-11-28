<?php

declare(strict_types=1);

use App\Http\Controller\AuthController;
use App\Http\Controller\PasswordController;
use App\Http\Middleware\AuthMiddleware;
use App\Http\Middleware\CsrfMiddleware;
use Slim\Routing\RouteCollectorProxy;

// Authentication routes, registered inside the /api group (see config/routes.php).
//
// Slim runs the most recently added middleware first, so every chain below is listed in reverse of its
// execution order. Resulting order, per docs/architecture.md section 5.5: 401 (Auth) or 403 (Csrf), then 429.
return static function (RouteCollectorProxy $group): void {
    // Group callbacks must not be `static`: Slim binds them to the container.
    $group->group('/auth', function (RouteCollectorProxy $auth): void {
        // Public. Login and forgot-password enforce their own, finer limits inside the services.
        $auth->post('/register', [AuthController::class, 'register'])
            ->add('middleware.rate_limit.global')
            ->add('middleware.rate_limit.register');
        $auth->post('/login', [AuthController::class, 'login'])
            ->add('middleware.rate_limit.global');
        $auth->post('/forgot-password', [PasswordController::class, 'forgot'])
            ->add('middleware.rate_limit.global');
        $auth->post('/reset-password', [PasswordController::class, 'reset'])
            ->add('middleware.rate_limit.global');

        // Authenticated by the refresh cookie, hence the CSRF checks instead of a bearer token.
        $auth->group('', function (RouteCollectorProxy $cookieAuth): void {
            $cookieAuth->post('/refresh', [AuthController::class, 'refresh']);
            $cookieAuth->post('/logout', [AuthController::class, 'logout']);
        })
            ->add('middleware.rate_limit.global')
            ->add(CsrfMiddleware::class);

        // Authenticated by the access token.
        $auth->group('', function (RouteCollectorProxy $bearerAuth): void {
            $bearerAuth->post('/logout-all', [AuthController::class, 'logoutAll']);
            $bearerAuth->get('/me', [AuthController::class, 'me']);
            $bearerAuth->patch('/me', [AuthController::class, 'updateMe']);
            $bearerAuth->put('/password', [PasswordController::class, 'change']);
        })
            ->add('middleware.rate_limit.global')
            ->add(AuthMiddleware::class);
    });
};
