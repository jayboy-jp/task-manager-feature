<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\AuthTestCase;
use Tests\Support\TokenFactory;

/** AuthMiddleware and RequireRoleMiddleware, observed on GET /api/auth/me and GET /api/admin/users. */
final class AuthMiddlewareTest extends AuthTestCase
{
    private function me(?string $authorization): ResponseInterface
    {
        return $this->request('GET', '/api/auth/me', $authorization === null ? [] : ['Authorization' => $authorization]);
    }

    private function tokens(): TokenFactory
    {
        return $this->container->get(TokenFactory::class);
    }

    /** @return iterable<string, array{?string}> */
    public static function missingCredentials(): iterable
    {
        yield 'no header' => [null];
        yield 'empty header' => [''];
        yield 'basic scheme' => ['Basic dXNlcjpwYXNz'];
        yield 'bearer without token' => ['Bearer'];
        yield 'bearer with spaces in the token' => ['Bearer a b'];
        yield 'bare token without scheme' => ['abc.def.ghi'];
    }

    #[DataProvider('missingCredentials')]
    public function testAMissingOrNonBearerHeaderIs401TokenMissing(?string $authorization): void
    {
        $response = $this->me($authorization);

        $this->assertError($response, 401, 'token_missing');
        self::assertSame('Bearer realm="task-manager-api"', $response->getHeaderLine('WWW-Authenticate'));
    }

    public function testAValidTokenIsAcceptedWhateverTheCaseOfTheScheme(): void
    {
        $token = $this->tokens()->valid($this->users()->create());

        self::assertSame(200, $this->me('Bearer ' . $token)->getStatusCode());
        self::assertSame(200, $this->me('bearer ' . $token)->getStatusCode());
    }

    public function testAnExpiredTokenIs401TokenExpired(): void
    {
        $response = $this->me('Bearer ' . $this->tokens()->expired($this->users()->create()));

        $this->assertError($response, 401, 'token_expired');
        self::assertStringContainsString('error="invalid_token"', $response->getHeaderLine('WWW-Authenticate'));
    }

    /** @return iterable<string, array{string}> */
    public static function brokenTokens(): iterable
    {
        yield 'forged signature' => ['forged'];
        yield 'alg none' => ['algNone'];
        yield 'HS384 instead of HS256' => ['hs384'];
    }

    #[DataProvider('brokenTokens')]
    public function testAForgedOrDowngradedTokenIs401TokenInvalid(string $variant): void
    {
        $this->assertError($this->me('Bearer ' . $this->tokens()->{$variant}($this->users()->create())), 401, 'token_invalid');
    }

    public function testAWrongIssuerOrAudienceOrGarbageIs401TokenInvalid(): void
    {
        $user = $this->users()->create();

        $this->assertError($this->me('Bearer ' . $this->tokens()->withIssuer($user, 'other')), 401, 'token_invalid');
        $this->assertError($this->me('Bearer ' . $this->tokens()->withAudience($user, 'other')), 401, 'token_invalid');
        $this->assertError($this->me('Bearer not.a.jwt'), 401, 'token_invalid');
    }

    public function testATokenForAUserThatNoLongerExistsIs401TokenInvalid(): void
    {
        $user = $this->users()->create();
        $token = $this->tokens()->valid($user);
        $this->pdo->exec('DELETE FROM users');

        $this->assertError($this->me('Bearer ' . $token), 401, 'token_invalid');
    }

    public function testADeactivatedUserIsLockedOutAtOnceNotWhenTheTokenExpires(): void
    {
        $user = $this->users()->create();
        $token = $this->tokens()->valid($user);
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE id = {$user->id}");

        $response = $this->me('Bearer ' . $token);

        $this->assertError($response, 401, 'token_invalid');
        self::assertSame('Account is deactivated.', $this->json($response)['error']['message'] ?? null);
    }

    public function testTokensIssuedBeforeTokensValidAfterAreRevokedButTheSameSecondIsNot(): void
    {
        $user = $this->users()->create();
        $token = $this->tokens()->valid($user);

        $this->pdo->exec("UPDATE users SET tokens_valid_after = '2026-11-27 10:00:00' WHERE id = {$user->id}");
        // iat equal to the cut-off is still valid: that is the session that has just changed the password.
        self::assertSame(200, $this->me('Bearer ' . $token)->getStatusCode());

        $this->pdo->exec("UPDATE users SET tokens_valid_after = '2026-11-27 10:00:01' WHERE id = {$user->id}");
        $response = $this->me('Bearer ' . $token);
        $this->assertError($response, 401, 'token_invalid');
        self::assertSame('Session was revoked.', $this->json($response)['error']['message'] ?? null);
    }

    public function testTheRoleIsTakenFromTheDatabaseNotFromTheToken(): void
    {
        $admin = $this->users()->create(role: Role::Admin);
        $token = $this->tokens()->valid($admin);
        self::assertSame(200, $this->request('GET', '/api/admin/users', $this->bearer($token))->getStatusCode());

        $this->pdo->exec('UPDATE users SET role_id = ' . Role::User->id() . " WHERE id = {$admin->id}");

        // The token still claims "admin", but the very next request is refused.
        $this->assertError($this->request('GET', '/api/admin/users', $this->bearer($token)), 403, 'forbidden');
        $data = $this->data($this->me('Bearer ' . $token));
        self::assertSame('user', $data['role']);
    }

    public function testAPromotionIsAlsoEffectiveImmediately(): void
    {
        $user = $this->users()->create();
        $token = $this->tokens()->valid($user);
        $this->assertError($this->request('GET', '/api/admin/users', $this->bearer($token)), 403, 'forbidden');

        $this->pdo->exec('UPDATE users SET role_id = ' . Role::Admin->id() . " WHERE id = {$user->id}");

        self::assertSame(200, $this->request('GET', '/api/admin/users', $this->bearer($token))->getStatusCode());
    }

    public function testAuthenticationIsCheckedBeforeTheRole(): void
    {
        $this->assertError($this->request('GET', '/api/admin/users'), 401, 'token_missing');
    }

    public function testTheAuthenticatedUserIsTheDatabaseUserAndIsNotInfluencedByRequestInput(): void
    {
        $victim = $this->users()->create('victim@example.com');
        $caller = $this->users()->create('caller@example.com');

        $headers = $this->bearer($this->tokens()->valid($caller)) + ['X-User-Id' => (string) $victim->id];

        $response = $this->request('GET', '/api/auth/me?user_id=' . $victim->id, $headers);

        self::assertSame($caller->id, $this->data($response)['id']);
    }

    public function testThePublicRoutesNeedNoToken(): void
    {
        self::assertSame(200, $this->request('GET', '/api/health')->getStatusCode());
        $this->assertError($this->post('/api/auth/login', []), 422, 'validation_failed');
        $this->assertError($this->post('/api/auth/forgot-password', []), 422, 'validation_failed');
    }

    public function testEverythingProtectedRefusesAnonymousCalls(): void
    {
        $routes = [
            ['GET', '/api/auth/me'], ['PATCH', '/api/auth/me'], ['PUT', '/api/auth/password'], ['POST', '/api/auth/logout-all'],
            ['GET', '/api/admin/users'], ['GET', '/api/admin/users/options'], ['GET', '/api/admin/users/1'],
            ['PATCH', '/api/admin/users/1'], ['GET', '/api/admin/audit-logs'],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->assertError($this->request($method, $uri), 401, 'token_missing');
        }
    }

    public function testDeactivationEndsBothTheAccessTokenAndTheRefreshCookie(): void
    {
        $user = $this->users()->create();
        $session = $this->signIn($user);
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE id = {$user->id}");

        $this->assertError($this->refresh($session['refresh']), 401, 'token_invalid');
        $this->assertError($this->me('Bearer ' . $session['access']), 401, 'token_invalid');
    }
}
