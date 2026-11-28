<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Config\ConfigurationException;
use App\Config\JwtSettings;
use App\Domain\Role;
use App\Domain\User;
use App\Exception\TokenExpiredException;
use App\Exception\TokenInvalidException;
use App\Security\JwtService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;
use Tests\Support\TokenFactory;

final class JwtServiceTest extends TestCase
{
    private const SECRET = 'unit-test-secret-unit-test-secret-unit-test-secret-0123456789';

    private FrozenClock $clock;
    private JwtSettings $settings;
    private JwtService $jwt;
    private TokenFactory $tokens;
    private User $user;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->settings = new JwtSettings(self::SECRET, 900, 'task-manager-api', 'task-manager-web', 5);
        $this->jwt = new JwtService($this->settings, $this->clock);
        $this->tokens = new TokenFactory($this->jwt, $this->settings, $this->clock);
        $now = new DateTimeImmutable('2026-01-01');
        $this->user = new User(42, 'Jane', 'jane@example.com', 'hash', Role::Admin, true, null, null, $now, $now);
    }

    public function testAnIssuedTokenVerifiesAndCarriesTheClaims(): void
    {
        $issued = $this->jwt->issue($this->user);
        $claims = $this->jwt->verify($issued->token);

        self::assertSame(900, $issued->expiresIn);
        self::assertSame(42, $claims->userId);
        self::assertSame(Role::Admin, $claims->role);
        self::assertSame($this->clock->now()->getTimestamp(), $claims->issuedAt->getTimestamp());
        self::assertSame($this->clock->now()->getTimestamp() + 900, $claims->expiresAt->getTimestamp());
        self::assertSame($issued->jti, $claims->jti);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $claims->jti);
    }

    public function testEveryTokenGetsItsOwnJti(): void
    {
        self::assertNotSame($this->jwt->issue($this->user)->jti, $this->jwt->issue($this->user)->jti);
    }

    public function testATokenExpiresWithTheClockAndTheLeewayIsHonoured(): void
    {
        $token = $this->jwt->issue($this->user)->token;

        $this->clock->advance('+900 seconds');
        self::assertSame(42, $this->jwt->verify($token)->userId, 'inside the 5 s leeway');

        $this->clock->advance('+6 seconds');
        $this->expectException(TokenExpiredException::class);
        $this->jwt->verify($token);
    }

    public function testAnExpiredTokenIsReportedAsExpiredNotInvalid(): void
    {
        $this->expectException(TokenExpiredException::class);
        $this->jwt->verify($this->tokens->expired($this->user));
    }

    /** @return iterable<string, array{string}> */
    public static function brokenTokens(): iterable
    {
        yield 'forged signature' => ['forged'];
        yield 'alg none' => ['algNone'];
        yield 'other HMAC algorithm' => ['hs384'];
    }

    #[DataProvider('brokenTokens')]
    public function testAForgedOrDowngradedTokenIsInvalid(string $variant): void
    {
        $this->expectException(TokenInvalidException::class);
        $this->jwt->verify($this->tokens->{$variant}($this->user));
    }

    public function testAWrongIssuerOrAudienceIsInvalid(): void
    {
        foreach ([$this->tokens->withIssuer($this->user, 'someone-else'), $this->tokens->withAudience($this->user, 'another-app')] as $token) {
            try {
                $this->jwt->verify($token);
                self::fail('Expected TokenInvalidException.');
            } catch (TokenInvalidException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function garbage(): iterable
    {
        yield 'empty' => [''];
        yield 'not a jwt' => ['hello'];
        yield 'two segments' => ['aaa.bbb'];
        yield 'bad base64' => ['!!!.???.***'];
    }

    #[DataProvider('garbage')]
    public function testMalformedInputIsInvalid(string $jwt): void
    {
        $this->expectException(TokenInvalidException::class);
        $this->jwt->verify($jwt);
    }

    public function testATokenWithMalformedClaimsIsInvalid(): void
    {
        $encode = static fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $now = $this->clock->now()->getTimestamp();
        $claims = [
            'iss' => 'task-manager-api', 'aud' => 'task-manager-web', 'sub' => 'abc', 'role' => 'admin',
            'iat' => $now, 'exp' => $now + 60, 'jti' => 'x',
        ];
        $header = $encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = $encode($claims);
        $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $header . '.' . $payload, self::SECRET, true)), '+/', '-_'), '=');

        $this->expectException(TokenInvalidException::class);
        $this->jwt->verify($header . '.' . $payload . '.' . $signature);
    }

    public function testAShortKeyIsRejectedAtConstruction(): void
    {
        $this->expectException(ConfigurationException::class);
        new JwtService(new JwtSettings('too-short', 900, 'i', 'a', 0), $this->clock);
    }
}
