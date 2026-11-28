<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Config\PasswordSettings;
use App\Security\PasswordHasher;
use PHPUnit\Framework\TestCase;

final class PasswordHasherTest extends TestCase
{
    private function hasher(int $memoryKib = 1024, int $timeCost = 1): PasswordHasher
    {
        return new PasswordHasher(new PasswordSettings(3600, $memoryKib, $timeCost, 4));
    }

    public function testHashesVerifyAndAreSalted(): void
    {
        $hasher = $this->hasher();
        $first = $hasher->hash('Correct-Horse-9');
        $second = $hasher->hash('Correct-Horse-9');

        self::assertNotSame($first, $second);
        self::assertTrue($hasher->verify('Correct-Horse-9', $first));
        self::assertFalse($hasher->verify('correct-horse-9', $first));
        self::assertFalse($hasher->verify('', $first));
    }

    public function testArgon2idIsUsedWhenThePhpBuildHasIt(): void
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            self::markTestSkipped('This PHP build has no Argon2.');
        }

        self::assertStringStartsWith('$argon2id$', $this->hasher()->hash('Correct-Horse-9'));
    }

    public function testAHashMadeWithOlderCostParametersNeedsARehash(): void
    {
        $old = $this->hasher(1024, 1)->hash('Correct-Horse-9');

        self::assertFalse($this->hasher(1024, 1)->needsRehash($old));
        self::assertTrue($this->hasher(2048, 2)->needsRehash($old));
    }

    public function testDummyVerifyNeverThrowsAndReturnsNothing(): void
    {
        $hasher = $this->hasher();
        $hasher->dummyVerify('whatever');
        $hasher->dummyVerify('');

        $this->addToAssertionCount(1);
    }
}
