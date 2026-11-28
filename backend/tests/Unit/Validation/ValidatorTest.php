<?php

declare(strict_types=1);

namespace Tests\Unit\Validation;

use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Exception\BadRequestException;
use App\Exception\ValidationException;
use App\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The rules that are easy to get subtly wrong. The happy paths are exercised through the controllers. */
final class ValidatorTest extends TestCase
{
    public function testStringIsTrimmedAndCountedInCharactersNotBytes(): void
    {
        $v = Validator::forBody(['title' => "  \u{00e9}\u{00e9}\u{00e9}  "]);

        self::assertSame("\u{00e9}\u{00e9}\u{00e9}", $v->string('title', 1, 3));
        self::assertTrue($v->passes());
    }

    public function testStringLengthLimitIsInclusive(): void
    {
        $ok = Validator::forBody(['t' => str_repeat('a', 200)]);
        $tooLong = Validator::forBody(['t' => str_repeat('a', 201)]);

        self::assertNotNull($ok->string('t', 1, 200));
        self::assertNull($tooLong->string('t', 1, 200));
        self::assertSame(['t' => ['T must be at most 200 characters.']], $tooLong->errors());
    }

    public function testControlCharactersAreRejectedButNewlinesAndTabsAreAllowed(): void
    {
        $multiline = Validator::forBody(['d' => "line one\n\tline two"]);
        $nul = Validator::forBody(['d' => "bad\x00byte"]);
        $escape = Validator::forBody(['d' => "bad\x1bbyte"]);

        self::assertSame("line one\n\tline two", $multiline->string('d', 1, 100));
        self::assertNull($nul->string('d'));
        self::assertNull($escape->string('d'));
        self::assertFalse($nul->passes());
    }

    public function testInvalidUtf8IsRejected(): void
    {
        $v = Validator::forBody(['d' => "\xC3\x28"]);

        self::assertNull($v->string('d'));
        self::assertFalse($v->passes());
    }

    public function testBlankHandlingDependsOnNullable(): void
    {
        $strict = Validator::forBody(['d' => '   ']);
        $nullable = Validator::forBody(['d' => '   ']);

        self::assertNull($strict->string('d', 1, 10, required: false));
        self::assertFalse($strict->passes());
        self::assertNull($nullable->string('d', 1, 10, required: false, nullable: true));
        self::assertTrue($nullable->passes());
    }

    public function testExplicitNullIsDistinguishedFromAbsent(): void
    {
        $v = Validator::forBody(['description' => null]);

        self::assertTrue($v->has('description'));
        self::assertFalse($v->has('title'));
        self::assertNull($v->string('description', 1, 10, required: false, nullable: true));
        self::assertTrue($v->passes());
    }

    public function testNullForANonNullableFieldIsAnError(): void
    {
        $v = Validator::forBody(['title' => null]);

        self::assertNull($v->string('title'));
        self::assertArrayHasKey('title', $v->errors());
    }

    public function testRequiredFieldIsReportedWhenMissing(): void
    {
        $v = Validator::forBody([]);

        $v->string('title');
        $v->email('email');

        self::assertSame(['Title is required.'], $v->errors()['title']);
        self::assertSame(['Email is required.'], $v->errors()['email']);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function emails(): iterable
    {
        yield 'plain' => ['jane@example.com', true];
        yield 'plus tag' => ['jane+tasks@example.co.uk', true];
        yield 'no domain dot' => ['jane@localhost', false];
        yield 'no at sign' => ['jane.example.com', false];
        yield 'space inside' => ['ja ne@example.com', false];
        yield 'double at' => ['a@b@example.com', false];
        yield 'empty local part' => ['@example.com', false];
    }

    #[DataProvider('emails')]
    public function testEmailValidation(string $input, bool $valid): void
    {
        $v = Validator::forBody(['email' => $input]);

        $result = $v->email('email');

        self::assertSame($valid, $result !== null);
        self::assertSame($valid, $v->passes());
    }

    public function testEmailIsTrimmedAndLowerCased(): void
    {
        self::assertSame('jane@example.com', Validator::forBody(['email' => '  Jane@Example.COM '])->email('email'));
    }

    public function testEmailLongerThan254CharactersIsRejected(): void
    {
        $v = Validator::forBody(['email' => str_repeat('a', 245) . '@example.com']);

        self::assertNull($v->email('email'));
        self::assertFalse($v->passes());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function passwords(): iterable
    {
        yield 'letters and digits' => ['abcdefgh12', true];
        yield 'surrounding spaces are part of it' => [' abcdefgh1 ', true];
        yield 'too short' => ['abc123', false];
        yield 'no digit' => ['abcdefghijk', false];
        yield 'no letter' => ['1234567890', false];
        yield 'exactly 128' => [str_repeat('a', 127) . '1', true];
        yield 'over 128' => [str_repeat('a', 128) . '1', false];
        yield 'control character' => ["abcdefgh1\x07", false];
    }

    #[DataProvider('passwords')]
    public function testPasswordRules(string $input, bool $valid): void
    {
        $v = Validator::forBody(['password' => $input]);

        $result = $v->password('password');

        self::assertSame($valid, $result !== null);
        if ($valid) {
            self::assertSame($input, $result, 'A password is never trimmed or altered.');
        }
    }

    public function testBodyIntegersAreStrictButQueryStringsAcceptDigits(): void
    {
        $body = Validator::forBody(['n' => '5', 'f' => 5.0, 'ok' => 5]);
        $query = Validator::forQuery(['n' => '5', 'f' => '5.0', 'neg' => '-1', 'big' => str_repeat('9', 30)]);

        self::assertNull($body->int('n'));
        self::assertNull($body->int('f'));
        self::assertSame(5, $body->int('ok'));
        self::assertSame(5, $query->int('n'));
        self::assertNull($query->int('f'));
        self::assertNull($query->int('neg', 1));
        self::assertNull($query->int('big'));
    }

    public function testIntBoundsAreInclusive(): void
    {
        $v = Validator::forQuery(['a' => '1', 'b' => '100', 'c' => '101', 'd' => '0']);

        self::assertSame(1, $v->int('a', 1, 100));
        self::assertSame(100, $v->int('b', 1, 100));
        self::assertNull($v->int('c', 1, 100));
        self::assertNull($v->int('d', 1, 100));
        self::assertSame(['Must be an integer between 1 and 100.'], $v->errors()['c']);
    }

    public function testBooleansFromQueryStringsAndBodies(): void
    {
        $query = Validator::forQuery(['a' => 'true', 'b' => '0', 'c' => 'yes']);
        $body = Validator::forBody(['a' => true, 'b' => 'true']);

        self::assertTrue($query->bool('a'));
        self::assertFalse($query->bool('b'));
        self::assertNull($query->bool('c'));
        self::assertTrue($body->bool('a'));
        self::assertNull($body->bool('b'));
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function dates(): iterable
    {
        yield 'valid' => ['2026-11-27', true];
        yield 'leap day' => ['2028-02-29', true];
        yield 'not a leap year' => ['2027-02-29', false];
        yield 'impossible day' => ['2026-02-30', false];
        yield 'month 13' => ['2026-13-01', false];
        yield 'not zero padded' => ['2026-1-5', false];
        yield 'with time' => ['2026-11-27T10:00:00Z', false];
        yield 'before 1970' => ['1969-12-31', false];
        yield 'after 2100' => ['2101-01-01', false];
        yield 'lower bound' => ['1970-01-01', true];
        yield 'upper bound' => ['2100-12-31', true];
        yield 'integer' => [20261127, false];
    }

    #[DataProvider('dates')]
    public function testDateIsARealCalendarDayInRange(mixed $input, bool $valid): void
    {
        $v = Validator::forBody(['due' => $input]);

        $result = $v->date('due');

        self::assertSame($valid, $result !== null);
        self::assertSame($valid, $v->passes());
    }

    public function testDateMayBeClearedWithNull(): void
    {
        $v = Validator::forBody(['due' => null]);

        self::assertNull($v->date('due'));
        self::assertTrue($v->passes());
    }

    public function testEnumMatchIsExactAndCaseSensitive(): void
    {
        $v = Validator::forBody(['a' => 'in-progress', 'b' => 'In-Progress', 'c' => 3]);

        self::assertSame(TaskStatus::InProgress, $v->enum('a', TaskStatus::class));
        self::assertNull($v->enum('b', TaskStatus::class));
        self::assertNull($v->enum('c', TaskStatus::class));
        self::assertSame(['Must be one of: todo, in-progress, done.'], $v->errors()['b']);
    }

    public function testEnumListSplitsDeduplicatesAndAllowsExtraValues(): void
    {
        $v = Validator::forQuery(['priority' => 'high, low,high,,urgent', 'status' => 'none,done']);

        self::assertSame([TaskPriority::High, TaskPriority::Low, TaskPriority::Urgent], $v->enumList('priority', TaskPriority::class));
        self::assertSame(['none', TaskStatus::Done], $v->enumList('status', TaskStatus::class, ['none']));
        self::assertSame([], $v->enumList('absent', TaskStatus::class));
        self::assertTrue($v->passes());
    }

    public function testEnumListRejectsTheWholeListWhenOneItemIsUnknown(): void
    {
        $v = Validator::forQuery(['priority' => 'high,sky-high']);

        self::assertSame([], $v->enumList('priority', TaskPriority::class));
        self::assertSame(['Each value must be one of: low, medium, high, urgent.'], $v->errors()['priority']);
    }

    public function testOnePassReportsEveryProblem(): void
    {
        $v = Validator::forBody(['title' => '', 'due_date' => 'tomorrow', 'priority' => 'asap']);

        $v->string('title');
        $v->date('due_date');
        $v->enum('priority', TaskPriority::class);

        self::assertSame(['title', 'due_date', 'priority'], array_keys($v->errors()));
    }

    public function testBodiesThrowValidationFailedAndQueriesThrowInvalidQuery(): void
    {
        $body = Validator::forBody([]);
        $body->string('title');
        $query = Validator::forQuery(['page' => 'x']);
        $query->int('page');

        try {
            $body->throwIfInvalid();
            self::fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame('validation_failed', $e->errorCode());
            self::assertArrayHasKey('title', $e->fields());
        }

        try {
            $query->throwIfInvalid();
            self::fail('Expected a BadRequestException.');
        } catch (BadRequestException $e) {
            self::assertSame(400, $e->status());
            self::assertSame('invalid_query', $e->errorCode());
            self::assertArrayHasKey('page', $e->fields());
        }
    }

    public function testThrowIfInvalidIsSilentWhenEverythingPasses(): void
    {
        $v = Validator::forBody(['title' => 'ok']);
        $v->string('title');

        $v->throwIfInvalid();

        self::assertTrue($v->passes());
    }
}
