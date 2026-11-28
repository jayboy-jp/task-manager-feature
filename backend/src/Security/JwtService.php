<?php

declare(strict_types=1);

namespace App\Security;

use App\Config\ConfigurationException;
use App\Config\JwtSettings;
use App\Domain\Role;
use App\Domain\User;
use App\Exception\TokenExpiredException;
use App\Exception\TokenInvalidException;
use DateTimeImmutable;
use DateTimeZone;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Issues and verifies the short-lived access tokens (HS256).
 *
 * Security properties worth knowing when reading this class:
 *  - The algorithm is pinned by the `Key` object, never read from the token
 *    header, so `alg: none` and HS384/RS256 confusion attacks are rejected.
 *  - firebase/php-jwt 7 refuses HMAC keys under 32 bytes. The constructor checks
 *    that up front, so a bad secret fails at boot instead of on the first login.
 *  - `iss` and `aud` are checked here because the library does not know them.
 *  - Time comes from the injected clock, not from the system clock, so expiry
 *    is testable and consistent with the rest of the application.
 */
final class JwtService
{
    private const ALGORITHM = 'HS256';
    private const MIN_KEY_BYTES = 32;

    public function __construct(
        private readonly JwtSettings $settings,
        private readonly ClockInterface $clock,
    ) {
        if (strlen($settings->secret) < self::MIN_KEY_BYTES) {
            throw new ConfigurationException('JWT_SECRET must be at least 32 characters long.');
        }
    }

    public function issue(User $user): IssuedAccessToken
    {
        // Whole seconds: JWT numeric dates are integers, and tokens_valid_after is compared with iat.
        $issuedAt = $this->clock->now()->getTimestamp();
        $jti = bin2hex(random_bytes(16));

        $token = JWT::encode([
            'iss' => $this->settings->issuer,
            'aud' => $this->settings->audience,
            'sub' => (string) $user->id,
            'role' => $user->role->value,
            'iat' => $issuedAt,
            'exp' => $issuedAt + $this->settings->accessTtlSeconds,
            'jti' => $jti,
        ], $this->settings->secret, self::ALGORITHM);

        return new IssuedAccessToken(
            token: $token,
            expiresIn: $this->settings->accessTtlSeconds,
            jti: $jti,
            issuedAt: $this->fromTimestamp($issuedAt),
        );
    }

    /**
     * @throws TokenExpiredException the signature is valid but `exp` has passed
     * @throws TokenInvalidException anything else: malformed, forged, wrong alg, issuer or audience
     */
    public function verify(string $jwt): AccessClaims
    {
        $payload = $this->decode($jwt);

        $audience = $payload['aud'] ?? null;
        $audienceMatches = is_string($audience)
            ? $audience === $this->settings->audience
            : (is_array($audience) && in_array($this->settings->audience, $audience, true));
        if (($payload['iss'] ?? null) !== $this->settings->issuer || !$audienceMatches) {
            throw new TokenInvalidException('Unexpected issuer or audience.');
        }

        $sub = $payload['sub'] ?? null;
        $role = is_string($payload['role'] ?? null) ? Role::tryFrom($payload['role']) : null;
        $iat = $payload['iat'] ?? null;
        $exp = $payload['exp'] ?? null;
        $jti = $payload['jti'] ?? null;

        $claimsAreWellFormed = is_string($sub) && ctype_digit($sub) && (int) $sub >= 1
            && $role !== null
            && is_int($iat) && is_int($exp)
            && is_string($jti) && $jti !== '';
        if (!$claimsAreWellFormed) {
            throw new TokenInvalidException('Token claims are malformed.');
        }

        return new AccessClaims((int) $sub, $role, $this->fromTimestamp($iat), $this->fromTimestamp($exp), $jti);
    }

    /** @return array<string, mixed> */
    private function decode(string $jwt): array
    {
        // The library reads these two statics; set them for this call only and always restore them.
        $previousTimestamp = JWT::$timestamp;
        $previousLeeway = JWT::$leeway;
        JWT::$timestamp = $this->clock->now()->getTimestamp();
        JWT::$leeway = $this->settings->leewaySeconds;

        try {
            $decoded = JWT::decode($jwt, new Key($this->settings->secret, self::ALGORITHM));
        } catch (ExpiredException $e) {
            throw new TokenExpiredException('Access token has expired.', 0, $e);
        } catch (Throwable $e) {
            throw new TokenInvalidException('Access token is invalid.', 0, $e);
        } finally {
            JWT::$timestamp = $previousTimestamp;
            JWT::$leeway = $previousLeeway;
        }

        /** @var array<string, mixed> $payload */
        $payload = (array) $decoded;

        return $payload;
    }

    private function fromTimestamp(int $timestamp): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'));
    }
}
