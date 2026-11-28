<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AuthTestCase;

final class RegisterTest extends AuthTestCase
{
    private const VALID = ['name' => 'Jane Doe', 'email' => 'jane@example.com', 'password' => 'Jane@12345'];

    public function testItCreatesTheAccountAndSignsItIn(): void
    {
        $response = $this->post('/api/auth/register', self::VALID);

        self::assertSame(201, $response->getStatusCode());
        $data = $this->data($response);
        self::assertSame('Bearer', $data['token_type']);
        self::assertSame(900, $data['expires_in']);
        self::assertIsString($data['access_token']);
        self::assertIsArray($data['user']);
        self::assertSame(['id', 'name', 'email', 'role', 'is_active', 'created_at', 'last_login_at'], array_keys($data['user']));
        self::assertSame('Jane Doe', $data['user']['name']);
        self::assertSame('user', $data['user']['role']);
        self::assertTrue($data['user']['is_active']);
        self::assertStringNotContainsString('password', (string) $response->getBody());
        self::assertStringNotContainsString($this->refreshCookie($response), (string) $response->getBody(), 'the refresh token only travels in the cookie');

        // The issued access token really works, and the refresh token really is stored (hashed).
        $me = $this->request('GET', '/api/auth/me', $this->bearer($this->accessToken($response)));
        self::assertSame(200, $me->getStatusCode());
        self::assertSame(1, $this->countRows('refresh_tokens', "token_hash = '" . hash('sha256', $this->refreshCookie($response)) . "'"));
    }

    public function testThePasswordIsStoredAsAnArgon2idHash(): void
    {
        $this->post('/api/auth/register', self::VALID);

        $hash = (string) $this->scalar("SELECT password_hash FROM users WHERE email = 'jane@example.com'");
        self::assertStringStartsWith('$argon2id$', $hash);
        self::assertNotSame('Jane@12345', $hash);
    }

    public function testTheEmailIsTrimmedAndLowerCasedAndTheNameTrimmed(): void
    {
        $response = $this->post('/api/auth/register', ['name' => '  Jane Doe ', 'email' => '  Jane@Example.COM ', 'password' => 'Jane@12345']);

        $user = $this->data($response)['user'];
        self::assertIsArray($user);
        self::assertSame('jane@example.com', $user['email']);
        self::assertSame('Jane Doe', $user['name']);
    }

    public function testTheRoleCanNeverBeChosenByTheClient(): void
    {
        $response = $this->post('/api/auth/register', self::VALID + ['role' => 'admin', 'role_id' => 1, 'is_active' => false]);

        $user = $this->data($response)['user'];
        self::assertIsArray($user);
        self::assertSame('user', $user['role']);
        self::assertTrue($user['is_active']);
    }

    public function testADuplicateEmailIs409EvenWithDifferentCase(): void
    {
        $this->post('/api/auth/register', self::VALID);

        $response = $this->post('/api/auth/register', ['email' => 'JANE@example.com'] + self::VALID);

        $this->assertError($response, 409, 'email_taken', ['email']);
        self::assertSame(1, $this->countRows('users'));
        self::assertSame(1, $this->countRows('refresh_tokens'), 'the failed attempt left no session behind');
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidBodies(): iterable
    {
        yield 'empty body' => [[], ['name', 'email', 'password']];
        yield 'blank name' => [['name' => '   '] + self::VALID, ['name']];
        yield 'name too long' => [['name' => str_repeat('n', 101)] + self::VALID, ['name']];
        yield 'bad email' => [['email' => 'not-an-email'] + self::VALID, ['email']];
        yield 'email without dotted domain' => [['email' => 'jane@localhost'] + self::VALID, ['email']];
        yield 'short password' => [['password' => 'Ab1'] + self::VALID, ['password']];
        yield 'password without digit' => [['password' => 'OnlyLettersHere'] + self::VALID, ['password']];
        yield 'password without letter' => [['password' => '1234567890123'] + self::VALID, ['password']];
        yield 'password too long' => [['password' => str_repeat('a1', 65)] + self::VALID, ['password']];
        yield 'non-string values' => [['name' => ['x'], 'email' => 5, 'password' => true], ['name', 'email', 'password']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $fields
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidInputIs422WithTheOffendingFields(array $body, array $fields): void
    {
        $response = $this->post('/api/auth/register', $body);

        $this->assertError($response, 422, 'validation_failed', $fields);
        self::assertSame(0, $this->countRows('users'));
    }

    public function testMalformedAndWronglyTypedBodiesAreRejectedBeforeAnythingHappens(): void
    {
        $this->assertError($this->send('POST', '/api/auth/register', ['Content-Type' => 'application/json'], '{nope'), 400, 'malformed_json');
        $this->assertError($this->send('POST', '/api/auth/register', ['Content-Type' => 'text/plain'], 'a=b'), 415, 'unsupported_media_type');
    }

    public function testRegistrationIsRateLimitedPerAddress(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true', 'RATE_LIMIT_REGISTER_IP_MAX' => '2']);

        $first = $this->post('/api/auth/register', ['email' => 'a@example.com'] + self::VALID);
        $second = $this->post('/api/auth/register', ['email' => 'b@example.com'] + self::VALID);
        $third = $this->post('/api/auth/register', ['email' => 'c@example.com'] + self::VALID);

        self::assertSame(201, $first->getStatusCode());
        self::assertSame(201, $second->getStatusCode());
        $this->assertError($third, 429, 'too_many_requests');
        self::assertSame('3600', $third->getHeaderLine('Retry-After'));
        // Another address is unaffected.
        $elsewhere = $this->post('/api/auth/register', ['email' => 'd@example.com'] + self::VALID, [], ['REMOTE_ADDR' => '198.51.100.20']);
        self::assertSame(201, $elsewhere->getStatusCode());
    }

    public function testTheRefreshCookieHasTheSecurityAttributes(): void
    {
        $header = $this->post('/api/auth/register', self::VALID)->getHeaderLine('Set-Cookie');

        self::assertMatchesRegularExpression('/^tm_refresh=[0-9a-f]{64}; Max-Age=604800; Path=\/api\/auth; HttpOnly; SameSite=Strict$/', $header);
    }

    public function testTheCookieIsSecureOnlyWhenTheSiteIsServedOverHttps(): void
    {
        $this->boot(['APP_URL' => 'https://tasks.example.com']);

        $header = $this->post('/api/auth/register', self::VALID)->getHeaderLine('Set-Cookie');

        self::assertStringEndsWith('; HttpOnly; SameSite=Strict; Secure', $header);
    }
}
