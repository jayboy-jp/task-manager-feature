<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Config\JwtSettings;
use App\Domain\User;
use App\Security\JwtService;
use Firebase\JWT\JWT;
use Psr\Clock\ClockInterface;

/**
 * Mints access tokens for tests: a valid one through the real JwtService, and the broken variants the 401 matrix
 * needs (expired, wrong signature, wrong issuer or audience, alg=none, a different HMAC algorithm).
 */
final class TokenFactory
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly JwtSettings $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    public function valid(User $user): string
    {
        return $this->jwt->issue($user)->token;
    }

    public function expired(User $user, int $secondsAgo = 3600): string
    {
        $now = $this->clock->now()->getTimestamp();

        return $this->encode($this->claims($user, ['iat' => $now - $secondsAgo - 900, 'exp' => $now - $secondsAgo]));
    }

    /** Signed with a key that is not the server's. */
    public function forged(User $user): string
    {
        return $this->encode($this->claims($user), 'some-other-secret-some-other-secret-0123456789');
    }

    public function withIssuer(User $user, string $issuer): string
    {
        return $this->encode($this->claims($user, ['iss' => $issuer]));
    }

    public function withAudience(User $user, string $audience): string
    {
        return $this->encode($this->claims($user, ['aud' => $audience]));
    }

    /** Right key, wrong algorithm: the verifier must pin HS256. */
    public function hs384(User $user): string
    {
        return $this->encode($this->claims($user), null, 'HS384');
    }

    /** An unsigned token (`alg: none`), the classic JWT downgrade attack. */
    public function algNone(User $user): string
    {
        $encode = static fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $encode(['typ' => 'JWT', 'alg' => 'none']) . '.' . $encode($this->claims($user)) . '.';
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function claims(User $user, array $overrides = []): array
    {
        $now = $this->clock->now()->getTimestamp();

        return array_merge([
            'iss' => $this->settings->issuer,
            'aud' => $this->settings->audience,
            'sub' => (string) $user->id,
            'role' => $user->role->value,
            'iat' => $now,
            'exp' => $now + $this->settings->accessTtlSeconds,
            'jti' => bin2hex(random_bytes(16)),
        ], $overrides);
    }

    /** @param array<string, mixed> $claims */
    private function encode(array $claims, ?string $secret = null, string $algorithm = 'HS256'): string
    {
        return JWT::encode($claims, $secret ?? $this->settings->secret, $algorithm);
    }
}
