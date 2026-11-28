<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\TokenGenerator;
use PHPUnit\Framework\TestCase;

final class TokenGeneratorTest extends TestCase
{
    public function testIdentifiersHaveTheDocumentedShape(): void
    {
        $generator = new TokenGenerator();

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $generator->token());
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $generator->requestId());
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $generator->familyId());
    }

    public function testTokensDoNotRepeat(): void
    {
        $generator = new TokenGenerator();

        self::assertNotSame($generator->token(), $generator->token());
    }

    public function testHashIsDeterministicSha256(): void
    {
        $generator = new TokenGenerator();

        self::assertSame(hash('sha256', 'abc'), $generator->hash('abc'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $generator->hash('abc'));
    }
}
