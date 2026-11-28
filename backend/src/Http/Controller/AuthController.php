<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\UnauthorizedException;
use App\Http\AuthSessionResponder;
use App\Http\Presenter\UserPresenter;
use App\Http\RefreshCookie;
use App\Http\RequestAttributes;
use App\Http\Responder;
use App\Service\AuthService;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Account and session endpoints. Thin on purpose: validate, call one AuthService method, present.
 * Authentication and rate limiting are route middleware (config/routes/auth.php).
 */
final class AuthController
{
    private const int NAME_MAX_LENGTH = 100;

    public function __construct(
        private readonly AuthService $auth,
        private readonly AuthSessionResponder $sessions,
        private readonly UserPresenter $presenter,
        private readonly RefreshCookie $cookie,
        private readonly Responder $responder,
    ) {
    }

    /** @param array<string, string> $args */
    public function register(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = Validator::forBody($this->body($request));
        $name = $body->string('name', 1, self::NAME_MAX_LENGTH);
        $email = $body->email('email');
        $password = $body->password('password');
        $body->throwIfInvalid();

        return $this->sessions->respond($this->auth->register((string) $name, (string) $email, (string) $password), 201);
    }

    /** @param array<string, string> $args */
    public function login(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = Validator::forBody($this->body($request));
        $email = $body->email('email');
        $password = $body->existingPassword('password');
        $body->throwIfInvalid();

        return $this->sessions->respond($this->auth->login((string) $email, (string) $password));
    }

    /** @param array<string, string> $args */
    public function refresh(ServerRequestInterface $request, array $args): ResponseInterface
    {
        try {
            return $this->sessions->respond($this->auth->refresh($this->presentedToken($request)));
        } catch (UnauthorizedException $e) {
            // A dead refresh token is useless: tell the browser to drop it so it stops sending it.
            return $this->responder->error(401, $e->errorCode(), $e->getMessage(), [], $e->headers() + ['Set-Cookie' => $this->cookie->clear()]);
        }
    }

    /** @param array<string, string> $args */
    public function logout(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $this->auth->logout($this->presentedToken($request));

        return $this->responder->noContent(['Set-Cookie' => $this->cookie->clear()]);
    }

    /** @param array<string, string> $args */
    public function logoutAll(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $this->auth->logoutAll(RequestAttributes::user($request));

        return $this->responder->noContent(['Set-Cookie' => $this->cookie->clear()]);
    }

    /** @param array<string, string> $args */
    public function me(ServerRequestInterface $request, array $args): ResponseInterface
    {
        return $this->responder->data($this->presenter->present(RequestAttributes::user($request)));
    }

    /** @param array<string, string> $args */
    public function updateMe(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = Validator::forBody($this->body($request));
        $name = $body->string('name', 1, self::NAME_MAX_LENGTH);
        $body->throwIfInvalid();

        $user = $this->auth->updateProfile(RequestAttributes::user($request), (string) $name);

        return $this->responder->data($this->presenter->present($user));
    }

    /** @return array<array-key, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    private function presentedToken(ServerRequestInterface $request): ?string
    {
        $token = $request->getCookieParams()[RefreshCookie::NAME] ?? null;

        return is_string($token) ? $token : null;
    }
}
