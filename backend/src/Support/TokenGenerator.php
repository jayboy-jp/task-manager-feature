<?php

declare(strict_types=1);

namespace App\Support;

/** Random identifiers and token hashing. Only the SHA-256 of a token is ever stored. */
final class TokenGenerator
{
    /** @return string 64 hex characters (256 bits from the OS CSPRNG) */
    public function token(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Deterministic lookup key for a token: high-entropy input, so a fast hash is the right tool. */
    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return string 16 hex characters, used as a log correlation id */
    public function requestId(): string
    {
        return bin2hex(random_bytes(8));
    }

    /** @return string 32 hex characters, identifies a refresh-token family */
    public function familyId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
