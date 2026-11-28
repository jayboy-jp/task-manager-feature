<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\AuthTestCase;
use Tests\Support\UserFactory;

final class LoginTest extends AuthTestCase
{
    public function testCorrectCredentialsReturnASessionAndTheCookie(): void
    {
        $user = $this->users()->create('jane@example.com', name: 'Jane');

        $response = $this->login('jane@example.com');

        self::assertSame(200, $response->getStatusCode());
        $data = $this->data($response);
        self::assertSame('Bearer', $data['token_type']);
        self::assertSame(900, $data['expires_in']);
        self::assertIsArray($data['user']);
        self::assertSame($user->id, $data['user']['id']);
        self::assertSame('2026-11-27T10:00:00Z', $data['user']['last_login_at'], 'the response already carries the new last_login_at');
        self::assertMatchesRegularExpression(
            '/^tm_refresh=[0-9a-f]{64}; Max-Age=604800; Path=\/api\/auth; HttpOnly; SameSite=Strict$/',
            $response->getHeaderLine('Set-Cookie'),
        );
        self::assertSame('2026-11-27 10:00:00', $this->scalar("SELECT last_login_at FROM users WHERE id = {$user->id}"));
    }

    public function testTheEmailIsCaseInsensitive(): void
    {
        $this->users()->create('jane@example.com');

        self::assertSame(200, $this->login('  JANE@Example.com ')->getStatusCode());
    }

    public function testEachLoginStartsItsOwnSession(): void
    {
        $user = $this->users()->create();

        $first = $this->signIn($user);
        $second = $this->signIn($user);

        self::assertNotSame($first['refresh'], $second['refresh']);
        self::assertSame(2, $this->countRows('refresh_tokens'));
        self::assertSame(2, (int) $this->scalar('SELECT COUNT(DISTINCT family_id) FROM refresh_tokens'));
    }

    public function testAWrongPasswordAndAnUnknownEmailAreIndistinguishable(): void
    {
        $this->users()->create('jane@example.com');

        $wrongPassword = $this->login('jane@example.com', 'Wrong-password-1');
        $unknownEmail = $this->login('nobody@example.com', 'Wrong-password-1');

        $this->assertError($wrongPassword, 401, 'invalid_credentials');
        $this->assertError($unknownEmail, 401, 'invalid_credentials');
        self::assertSame($this->data401($wrongPassword), $this->data401($unknownEmail));
        self::assertSame($wrongPassword->getHeaderLine('WWW-Authenticate'), $unknownEmail->getHeaderLine('WWW-Authenticate'));
        self::assertSame('', $wrongPassword->getHeaderLine('Set-Cookie'));
    }

    /** @return array<string, mixed> the error without its per-request id */
    private function data401(ResponseInterface $response): array
    {
        $error = $this->json($response)['error'];
        self::assertIsArray($error);
        unset($error['request_id']);

        return $error;
    }

    public function testADeactivatedAccountIs403OnlyForTheCorrectPassword(): void
    {
        $this->users()->create('gone@example.com', active: false);

        $this->assertError($this->login('gone@example.com'), 403, 'account_disabled');
        $this->assertError($this->login('gone@example.com', 'Wrong-password-1'), 401, 'invalid_credentials');
        self::assertSame(0, $this->countRows('refresh_tokens'));
    }

    public function testASuccessfulLoginUpgradesAnOutdatedHash(): void
    {
        $user = $this->users()->create('jane@example.com');
        $legacy = password_hash(UserFactory::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$legacy, $user->id]);

        self::assertSame(200, $this->login('jane@example.com')->getStatusCode());

        $upgraded = (string) $this->scalar("SELECT password_hash FROM users WHERE id = {$user->id}");
        self::assertStringStartsWith('$argon2id$', $upgraded);
        self::assertSame(200, $this->login('jane@example.com')->getStatusCode(), 'the upgraded hash still verifies');
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidBodies(): iterable
    {
        yield 'empty' => [[], ['email', 'password']];
        yield 'bad email' => [['email' => 'nope', 'password' => 'x'], ['email']];
        yield 'empty password' => [['email' => 'a@example.com', 'password' => ''], ['password']];
        yield 'password too long' => [['email' => 'a@example.com', 'password' => str_repeat('p', 129)], ['password']];
        yield 'wrong types' => [['email' => ['a'], 'password' => 12345], ['email', 'password']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $fields
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidInputIs422(array $body, array $fields): void
    {
        $this->assertError($this->post('/api/auth/login', $body), 422, 'validation_failed', $fields);
    }

    public function testAShortPasswordIsJudgedByTheHashNotThePolicy(): void
    {
        $this->users()->create('jane@example.com');

        $this->assertError($this->login('jane@example.com', 'x'), 401, 'invalid_credentials');
    }

    public function testFailedAttemptsPerAddressAndEmailAreLimitedAndTheLockoutIsAuditedOnce(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $this->users()->create('jane@example.com');

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->assertError($this->login('jane@example.com', 'Wrong-password-1'), 401, 'invalid_credentials');
        }
        $sixth = $this->login('jane@example.com', 'Wrong-password-1');
        $seventh = $this->login('jane@example.com');

        $this->assertError($sixth, 429, 'too_many_requests');
        self::assertSame('900', $sixth->getHeaderLine('Retry-After'));
        $this->assertError($seventh, 429, 'too_many_requests');
        self::assertSame('900', $seventh->getHeaderLine('Retry-After'));

        $audit = $this->row("SELECT actor_id, entity_type, entity_id, metadata FROM audit_logs WHERE action = 'auth.login_lockout'");
        self::assertIsArray($audit);
        self::assertNull($audit['actor_id']);
        self::assertSame('auth', $audit['entity_type']);
        self::assertSame(['email' => 'jane@example.com', 'attempts' => 6, 'window_seconds' => 900], json_decode((string) $audit['metadata'], true));
        self::assertSame(1, $this->countRows('audit_logs', "action = 'auth.login_lockout'"), 'one entry per window, not per refused request');
    }

    public function testAnotherEmailOrAddressIsNotLockedOut(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $this->users()->create('jane@example.com');
        $this->users()->create('sam@example.com');
        for ($attempt = 1; $attempt <= 6; ++$attempt) {
            $this->login('jane@example.com', 'Wrong-password-1');
        }

        self::assertSame(200, $this->login('sam@example.com')->getStatusCode());
        self::assertSame(200, $this->login('jane@example.com', server: ['REMOTE_ADDR' => '198.51.100.9'])->getStatusCode());
    }

    public function testASuccessfulLoginClearsTheFailedAttemptCounter(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true']);
        $this->users()->create('jane@example.com');
        for ($attempt = 1; $attempt <= 4; ++$attempt) {
            $this->login('jane@example.com', 'Wrong-password-1');
        }

        self::assertSame(200, $this->login('jane@example.com')->getStatusCode());

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->assertError($this->login('jane@example.com', 'Wrong-password-1'), 401, 'invalid_credentials');
        }
    }

    public function testTheLimitPerAddressCountsEveryEmail(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true', 'RATE_LIMIT_LOGIN_IP_MAX' => '3']);

        for ($i = 1; $i <= 3; ++$i) {
            $this->assertError($this->login("nobody{$i}@example.com", 'Wrong-password-1'), 401, 'invalid_credentials');
        }

        $this->assertError($this->login('nobody4@example.com', 'Wrong-password-1'), 429, 'too_many_requests');
    }

    public function testNeitherThePasswordNorTheTokensAreLogged(): void
    {
        $this->users()->create('jane@example.com');

        $this->login('jane@example.com', 'Wrong-password-1');
        $response = $this->login('jane@example.com');

        $logged = json_encode(array_map(static fn ($record) => $record->toArray(), $this->logs->getRecords()), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('Wrong-password-1', $logged);
        self::assertStringNotContainsString(UserFactory::PASSWORD, $logged);
        self::assertStringNotContainsString($this->refreshCookie($response), $logged);
    }
}
