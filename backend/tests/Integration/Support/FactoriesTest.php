<?php

declare(strict_types=1);

namespace Tests\Integration\Support;

use App\Domain\Role;
use App\Exception\TokenExpiredException;
use App\Exception\TokenInvalidException;
use App\Security\JwtService;
use App\Security\PasswordHasher;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\IntegrationTestCase;
use Tests\Support\TokenFactory;
use Tests\Support\UserFactory;

/** Proves the test helpers produce what they claim, against the real JwtService and database. */
final class FactoriesTest extends IntegrationTestCase
{
    private function users(): UserFactory
    {
        return $this->container->get(UserFactory::class);
    }

    private function tokens(): TokenFactory
    {
        return $this->container->get(TokenFactory::class);
    }

    private function jwt(): JwtService
    {
        return $this->container->get(JwtService::class);
    }

    public function testUserFactoryCreatesDistinctUsersWithAVerifiablePassword(): void
    {
        $factory = $this->users();

        $first = $factory->create();
        $second = $factory->admin();

        self::assertNotSame($first->email, $second->email);
        self::assertSame(Role::User, $first->role);
        self::assertSame(Role::Admin, $second->role);
        self::assertTrue($this->container->get(PasswordHasher::class)->verify(UserFactory::PASSWORD, $first->passwordHash));
    }

    public function testUserFactoryCanCreateAnInactiveUserWithRevokedSessions(): void
    {
        $user = $this->users()->create(active: false, tokensValidAfter: $this->clock->now());

        self::assertFalse($user->isActive);
        self::assertEquals($this->clock->now(), $user->tokensValidAfter);
    }

    public function testAValidTokenVerifiesAndCarriesTheUser(): void
    {
        $user = $this->users()->admin();

        $claims = $this->jwt()->verify($this->tokens()->valid($user));

        self::assertSame($user->id, $claims->userId);
        self::assertSame(Role::Admin, $claims->role);
    }

    public function testAnExpiredTokenIsReportedAsExpired(): void
    {
        $this->expectException(TokenExpiredException::class);

        $this->jwt()->verify($this->tokens()->expired($this->users()->create()));
    }

    /** @return iterable<string, array{string}> */
    public static function brokenTokens(): iterable
    {
        yield 'forged signature' => ['forged'];
        yield 'wrong issuer' => ['wrongIssuer'];
        yield 'wrong audience' => ['wrongAudience'];
        yield 'other HMAC algorithm' => ['hs384'];
        yield 'alg none' => ['algNone'];
        yield 'not a jwt' => ['garbage'];
    }

    #[DataProvider('brokenTokens')]
    public function testEveryBrokenTokenIsRejectedAsInvalid(string $kind): void
    {
        $user = $this->users()->create();
        $tokens = $this->tokens();
        $token = match ($kind) {
            'forged' => $tokens->forged($user),
            'wrongIssuer' => $tokens->withIssuer($user, 'someone-else'),
            'wrongAudience' => $tokens->withAudience($user, 'another-app'),
            'hs384' => $tokens->hs384($user),
            'algNone' => $tokens->algNone($user),
            default => 'not.a.jwt',
        };

        $this->expectException(TokenInvalidException::class);

        $this->jwt()->verify($token);
    }
}
