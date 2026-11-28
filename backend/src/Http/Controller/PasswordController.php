<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\AuthSessionResponder;
use App\Http\RequestAttributes;
use App\Http\Responder;
use App\Service\AuthService;
use App\Service\PasswordResetService;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Password change (signed in) and the forgot / reset flow (signed out). */
final class PasswordController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly PasswordResetService $resets,
        private readonly AuthSessionResponder $sessions,
        private readonly Responder $responder,
    ) {
    }

    /** @param array<string, string> $args */
    public function forgot(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = Validator::forBody($this->body($request));
        $email = $body->email('email');
        $body->throwIfInvalid();

        $this->resets->request((string) $email);

        // The same answer whether or not the address has an account.
        return $this->responder->accepted(['message' => 'If an account exists for that address, a reset link has been sent.']);
    }

    /** @param array<string, string> $args */
    public function reset(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = Validator::forBody($this->body($request));
        $token = $body->string('token', 16, 256);
        $password = $body->password('new_password');
        $body->throwIfInvalid();

        $this->resets->reset((string) $token, (string) $password);

        return $this->responder->data(['message' => 'Your password has been reset. Please sign in.']);
    }

    /** @param array<string, string> $args */
    public function change(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = Validator::forBody($this->body($request));
        $current = $body->existingPassword('current_password');
        $new = $body->password('new_password');
        $body->throwIfInvalid();

        $session = $this->auth->changePassword(RequestAttributes::user($request), (string) $current, (string) $new);

        return $this->sessions->respond($session);
    }

    /** @return array<array-key, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
