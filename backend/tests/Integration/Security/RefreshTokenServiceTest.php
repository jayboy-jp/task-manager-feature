<?php

declare(strict_types=1);

namespace Tests\Integration\Security;

use App\Domain\User;
use App\Exception\UnauthorizedException;
use App\Security\IssuedRefreshToken;
use App\Security\RefreshTokenService;
use Tests\Support\IntegrationTestCase;
use Tests\Support\UserFactory;

/** Rotation, reuse detection and the lifetime rules of docs/architecture.md section 6.3, against real MySQL. */
final class RefreshTokenServiceTest extends IntegrationTestCase
{
    private RefreshTokenService $service;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->container->get(RefreshTokenService::class);
        $this->user = $this->container->get(UserFactory::class)->create();
    }

    /** @return array<string, mixed> */
    private function rowFor(IssuedRefreshToken $token): array
    {
        $row = $this->row("SELECT * FROM refresh_tokens WHERE token_hash = '" . hash('sha256', $token->plain) . "'");
        self::assertIsArray($row);

        return $row;
    }

    private function assertRefused(string $code, string $presented): void
    {
        try {
            $this->service->rotate($presented);
            self::fail('Expected UnauthorizedException ' . $code);
        } catch (UnauthorizedException $e) {
            self::assertSame($code, $e->errorCode());
        }
    }

    public function testStartSessionStoresOnlyTheHashAndTheLifetimes(): void
    {
        $token = $this->service->startSession($this->user);

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token->plain);
        $row = $this->rowFor($token);
        self::assertSame(hash('sha256', $token->plain), $row['token_hash']);
        self::assertNotSame($token->plain, $row['token_hash']);
        self::assertSame('2026-12-04 10:00:00', $row['expires_at'], 'sliding window of 7 days');
        self::assertSame('2026-12-27 10:00:00', $row['family_expires_at'], 'absolute cap of 30 days');
        self::assertSame($token->expiresAt->format('Y-m-d H:i:s'), $row['expires_at']);
        self::assertNull($row['rotated_at']);
        self::assertNull($row['revoked_at']);
    }

    public function testRotationRetiresTheOldTokenAndIssuesASuccessorInTheSameFamily(): void
    {
        $first = $this->service->startSession($this->user);
        $this->clock->advance('+1 hour');

        $rotated = $this->service->rotate($first->plain);

        self::assertSame($this->user->id, $rotated->userId);
        self::assertNotSame($first->plain, $rotated->token->plain);
        $old = $this->rowFor($first);
        $new = $this->rowFor($rotated->token);
        self::assertSame('2026-11-27 11:00:00', $old['rotated_at']);
        self::assertNull($old['revoked_at']);
        self::assertSame($old['family_id'], $new['family_id']);
        self::assertSame($old['family_expires_at'], $new['family_expires_at']);
        self::assertSame('2026-12-04 11:00:00', $new['expires_at']);
    }

    public function testTheSuccessorWorksAndKeepsTheChainGoing(): void
    {
        $first = $this->service->startSession($this->user);
        $second = $this->service->rotate($first->plain)->token;
        $this->clock->advance('+1 minute');

        $third = $this->service->rotate($second->plain)->token;

        self::assertSame($this->rowFor($first)['family_id'], $this->rowFor($third)['family_id']);
    }

    public function testAnUnknownTokenIsInvalid(): void
    {
        $this->assertRefused('token_invalid', str_repeat('a', 64));
    }

    public function testARevokedTokenIsInvalid(): void
    {
        $token = $this->service->startSession($this->user);
        $this->service->revoke($token->plain);

        $this->assertRefused('token_invalid', $token->plain);
    }

    public function testPresentingARetiredTokenAgainInsideTheLeewayIsATolerableDuplicate(): void
    {
        $first = $this->service->startSession($this->user);
        $winner = $this->service->rotate($first->plain)->token;
        $this->clock->advance('+10 seconds');

        $duplicate = $this->service->rotate($first->plain)->token;

        self::assertNotSame($winner->plain, $duplicate->plain);
        self::assertSame('2026-11-27 10:00:00', $this->rowFor($first)['rotated_at'], 'the original rotation time is kept');
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM refresh_tokens WHERE revoked_at IS NOT NULL'));
        // Both successors are live and belong to the same family.
        $this->service->rotate($winner->plain);
        $this->service->rotate($duplicate->plain);
    }

    public function testReuseAfterTheLeewayRevokesTheWholeFamilyAndIsAudited(): void
    {
        $first = $this->service->startSession($this->user);
        $second = $this->service->rotate($first->plain)->token;
        $third = $this->service->rotate($second->plain)->token;
        $this->clock->advance('+11 seconds');

        $this->assertRefused('token_invalid', $first->plain);

        self::assertSame(3, (int) $this->scalar('SELECT COUNT(*) FROM refresh_tokens WHERE revoked_at IS NOT NULL'));
        $this->assertRefused('token_invalid', $third->plain);
        $audit = $this->row("SELECT actor_id, action, entity_type, entity_id, metadata FROM audit_logs WHERE action = 'auth.refresh_reuse_detected'");
        self::assertIsArray($audit);
        self::assertNull($audit['actor_id']);
        self::assertSame('user', $audit['entity_type']);
        self::assertSame($this->user->id, (int) $audit['entity_id']);
        self::assertSame(['family_id' => $this->rowFor($first)['family_id']], json_decode((string) $audit['metadata'], true));
    }

    public function testReuseDetectionDoesNotTouchOtherSessionsOfTheSameUser(): void
    {
        $phone = $this->service->startSession($this->user);
        $laptop = $this->service->startSession($this->user);
        $this->service->rotate($laptop->plain);
        $this->clock->advance('+1 minute');

        $this->assertRefused('token_invalid', $laptop->plain);

        self::assertNull($this->rowFor($phone)['revoked_at']);
        $this->service->rotate($phone->plain);
    }

    public function testASlidingWindowThatRanOutIsExpired(): void
    {
        $token = $this->service->startSession($this->user);
        $this->clock->advance('+7 days');

        $this->assertRefused('token_expired', $token->plain);
    }

    public function testTheAbsoluteLifetimeCapsEverySuccessorAndEndsTheSession(): void
    {
        $token = $this->service->startSession($this->user);
        // Refresh every 6 days (days 6, 12, 18, 24), as an always-open tab would.
        for ($refresh = 1; $refresh <= 4; ++$refresh) {
            $this->clock->advance('+6 days');
            $token = $this->service->rotate($token->plain)->token;
        }
        // The day-24 token would slide to day 31, but is capped at the 30 day limit of the session.
        $this->clock->advance('+6 days');
        self::assertSame('2026-12-27 10:00:00', $token->expiresAt->format('Y-m-d H:i:s'));

        $this->assertRefused('token_expired', $token->plain);
    }

    public function testADeactivatedUserCannotRefreshAndTheFamilyIsRevoked(): void
    {
        $token = $this->service->startSession($this->user);
        $this->container->get(\App\Repository\UserRepository::class)->updateAdminFields($this->user->id, ['is_active' => 0]);

        $this->assertRefused('token_invalid', $token->plain);

        self::assertNotNull($this->rowFor($token)['revoked_at']);
    }

    public function testASessionOlderThanTheUsersTokensValidAfterIsRefused(): void
    {
        $token = $this->service->startSession($this->user);
        $this->clock->advance('+5 minutes');
        $this->container->get(\App\Repository\UserRepository::class)->setTokensValidAfter($this->user->id, $this->clock->now());

        $this->assertRefused('token_invalid', $token->plain);
    }

    public function testRevokeEndsTheSessionOfOneTokenAndIgnoresUnknownOnes(): void
    {
        $token = $this->service->startSession($this->user);
        $successor = $this->service->rotate($token->plain)->token;

        $this->service->revoke($successor->plain);
        $this->service->revoke('not-a-real-token');

        self::assertNotNull($this->rowFor($token)['revoked_at']);
        self::assertNotNull($this->rowFor($successor)['revoked_at']);
    }

    public function testRevokeAllForUserEndsEverySessionOfThatUserOnly(): void
    {
        $other = $this->container->get(UserFactory::class)->create();
        $mine = [$this->service->startSession($this->user), $this->service->startSession($this->user)];
        $theirs = $this->service->startSession($other);

        $this->service->revokeAllForUser($this->user->id);

        foreach ($mine as $token) {
            self::assertNotNull($this->rowFor($token)['revoked_at']);
        }
        self::assertNull($this->rowFor($theirs)['revoked_at']);
    }

    public function testPurgeDeletesTokensThatExpiredMoreThanADayAgo(): void
    {
        $this->service->startSession($this->user);
        $this->clock->advance('+8 days');
        $recent = $this->service->startSession($this->user);

        self::assertSame(0, $this->service->purgeExpired(), 'expired less than a day ago: kept');

        $this->clock->advance('+1 day');
        self::assertSame(1, $this->service->purgeExpired());
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM refresh_tokens'));
        $this->rowFor($recent);
    }
}
