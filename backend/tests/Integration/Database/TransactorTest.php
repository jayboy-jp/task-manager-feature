<?php

declare(strict_types=1);

namespace Tests\Integration\Database;

use App\Database\Transactor;
use LogicException;
use RuntimeException;
use Tests\Support\IntegrationTestCase;

final class TransactorTest extends IntegrationTestCase
{
    private function insertUser(string $email): void
    {
        $this->pdo->prepare("INSERT INTO users (role_id, name, email, password_hash) VALUES (2, 'T', :email, 'x')")->execute(['email' => $email]);
    }

    private function userCount(): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM users');
    }

    public function testCommitsAndReturnsTheResultOfTheWork(): void
    {
        $expected = bin2hex(random_bytes(4));

        $result = (new Transactor($this->pdo))->run(function () use ($expected): string {
            $this->insertUser('a@example.test');

            return $expected;
        });

        self::assertSame($expected, $result);
        self::assertSame(1, $this->userCount());
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testRethrowsTheExceptionOfTheWork(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('boom');

        (new Transactor($this->pdo))->run(static function (): void {
            throw new RuntimeException('boom');
        });
    }

    public function testRollsBackEverythingWhenTheWorkThrows(): void
    {
        try {
            (new Transactor($this->pdo))->run(function (): void {
                $this->insertUser('a@example.test');
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
            // Expected: testRethrowsTheExceptionOfTheWork proves it propagates. Here only the side effects matter.
        }

        self::assertSame(0, $this->userCount());
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testRollsBackWhenASqlConstraintFailsMidway(): void
    {
        try {
            (new Transactor($this->pdo))->run(function (): void {
                $this->insertUser('dup@example.test');
                $this->insertUser('dup@example.test');
            });
        } catch (\PDOException) {
            self::assertSame(0, $this->userCount(), 'The first insert must have been rolled back.');

            return;
        }

        self::fail('Expected the duplicate e-mail to raise a PDOException.');
    }

    public function testIsNotReentrant(): void
    {
        $transactor = new Transactor($this->pdo);

        $this->expectException(LogicException::class);

        $transactor->run(static fn () => $transactor->run(static fn (): null => null));
    }
}
