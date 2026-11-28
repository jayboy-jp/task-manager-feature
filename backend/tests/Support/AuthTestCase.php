<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\User;
use App\Mail\Mailer;
use App\Support\AfterResponse;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Helpers for the authentication tests: requests that carry the refresh cookie, a recording mailer, and the
 * real login endpoint to obtain a session (these tests exercise the auth module itself, unlike ApiTestCase).
 */
abstract class AuthTestCase extends IntegrationTestCase
{
    protected const CSRF = ['X-Requested-With' => 'XMLHttpRequest'];

    protected FakeMailer $mailer;

    protected function boot(array $overrides = []): void
    {
        parent::boot($overrides);
        $this->mailer = new FakeMailer();
        $this->container->set(Mailer::class, $this->mailer);
    }

    protected function users(): UserFactory
    {
        return $this->container->get(UserFactory::class);
    }

    /**
     * @param array<string, string> $headers
     * @param array<array-key, mixed>|string|null $body
     * @param array<string, string> $cookies
     * @param array<string, string> $server
     */
    protected function send(
        string $method,
        string $uri,
        array $headers = [],
        array|string|null $body = null,
        array $cookies = [],
        array $server = [],
    ): ResponseInterface {
        $request = (new ServerRequestFactory())->createServerRequest($method, $uri, array_merge(['REMOTE_ADDR' => '203.0.113.7'], $server));
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $payload = is_array($body) ? ($body === [] ? '{}' : json_encode($body, JSON_THROW_ON_ERROR)) : $body;
            if (is_array($body)) {
                $request = $request->withHeader('Content-Type', 'application/json');
            }
            $request = $request->withBody((new StreamFactory())->createStream($payload));
        }

        return $this->app->handle($request->withCookieParams($cookies));
    }

    /**
     * @param array<array-key, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, string> $server
     */
    protected function post(string $uri, array $body = [], array $headers = [], array $server = []): ResponseInterface
    {
        return $this->send('POST', $uri, $headers, $body, [], $server);
    }

    /**
     * @param array<string, string> $server
     */
    protected function login(string $email, string $password = UserFactory::PASSWORD, array $server = []): ResponseInterface
    {
        return $this->post('/api/auth/login', ['email' => $email, 'password' => $password], [], $server);
    }

    /**
     * Signs the user in through the real endpoint.
     *
     * @return array{access: string, refresh: string}
     */
    protected function signIn(User $user, string $password = UserFactory::PASSWORD): array
    {
        $response = $this->login($user->email, $password);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return ['access' => $this->accessToken($response), 'refresh' => $this->refreshCookie($response)];
    }

    /** @param array<string, string> $extraHeaders */
    protected function refresh(?string $token, array $extraHeaders = self::CSRF): ResponseInterface
    {
        return $this->send('POST', '/api/auth/refresh', $extraHeaders, null, $token === null ? [] : ['tm_refresh' => $token]);
    }

    /** @return array<string, mixed> the `data` member of a success envelope */
    protected function data(ResponseInterface $response): array
    {
        $data = $this->json($response)['data'] ?? null;
        self::assertIsArray($data, (string) $response->getBody());

        /** @var array<string, mixed> $data */
        return $data;
    }

    protected function accessToken(ResponseInterface $response): string
    {
        $data = $this->data($response);
        self::assertIsString($data['access_token']);

        return $data['access_token'];
    }

    /** The value of the tm_refresh cookie a response sets (the plain token). */
    protected function refreshCookie(ResponseInterface $response): string
    {
        $header = $response->getHeaderLine('Set-Cookie');
        self::assertMatchesRegularExpression('/^tm_refresh=[0-9a-f]{64};/', $header);

        return substr($header, strlen('tm_refresh='), 64);
    }

    protected function sendDeferredWork(): void
    {
        $this->container->get(AfterResponse::class)->run();
    }

    protected function countRows(string $table, string $where = '1'): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {$table} WHERE {$where}");
    }
}
