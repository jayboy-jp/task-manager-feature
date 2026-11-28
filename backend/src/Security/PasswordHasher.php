<?php

declare(strict_types=1);

namespace App\Security;

use App\Config\PasswordSettings;

/**
 * Argon2id when the PHP build has it (the Docker image does), bcrypt otherwise.
 * The algorithm and cost live here only, so raising a cost in the environment
 * is picked up by needsRehash() and upgrades hashes at the next successful login.
 */
final class PasswordHasher
{
    private ?string $dummyHash = null;

    public function __construct(private readonly PasswordSettings $settings)
    {
    }

    public function hash(string $plain): string
    {
        return password_hash($plain, $this->algorithm(), $this->options());
    }

    public function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm(), $this->options());
    }

    /**
     * Spends the same time as a real verification. The login flow calls it when the
     * e-mail is unknown so response time does not reveal which accounts exist. The
     * hash is built lazily, once per process, with the live cost parameters.
     */
    public function dummyVerify(string $plain): void
    {
        $this->dummyHash ??= $this->hash(bin2hex(random_bytes(16)));
        password_verify($plain, $this->dummyHash);
    }

    private function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    /** @return array<string, int> */
    private function options(): array
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return [
                'memory_cost' => $this->settings->argon2MemoryKib,
                'time_cost' => $this->settings->argon2TimeCost,
                'threads' => 1,
            ];
        }

        return ['cost' => $this->settings->bcryptCost];
    }
}
