<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Presenter\UserPresenter;
use App\Service\AuthSession;
use Psr\Http\Message\ResponseInterface;

/**
 * The one place an AuthSession becomes an HTTP response: the `AuthSession` JSON of the contract in the body,
 * the refresh token only in the HttpOnly cookie (it never appears in the body).
 */
final class AuthSessionResponder
{
    public function __construct(
        private readonly Responder $responder,
        private readonly UserPresenter $users,
        private readonly RefreshCookie $cookie,
    ) {
    }

    public function respond(AuthSession $session, int $status = 200): ResponseInterface
    {
        return $this->responder->data(
            [
                'access_token' => $session->accessToken,
                'token_type' => 'Bearer',
                'expires_in' => $session->expiresIn,
                'user' => $this->users->present($session->user),
            ],
            status: $status,
            headers: ['Set-Cookie' => $this->cookie->issue($session->refreshToken, $session->refreshExpiresAt)],
        );
    }
}
