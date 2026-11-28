<?php

declare(strict_types=1);

namespace Tests\Unit\Repository;

use App\Repository\Like;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LikeTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function patterns(): iterable
    {
        yield 'plain' => ['report', '%report%'];
        yield 'percent' => ['100%', '%100!%%'];
        yield 'underscore' => ['a_b', '%a!_b%'];
        yield 'escape character itself' => ['hi!', '%hi!!%'];
        yield 'backslash is not special' => ['a\\b', '%a\\b%'];
        yield 'all together' => ['%_!', '%!%!_!!%'];
        yield 'unicode' => ['café', '%café%'];
    }

    #[DataProvider('patterns')]
    public function testContainsEscapesTheWildcards(string $term, string $expected): void
    {
        self::assertSame($expected, Like::contains($term));
    }
}
