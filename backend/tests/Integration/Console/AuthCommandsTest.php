<?php

declare(strict_types=1);

namespace Tests\Integration\Console;

use App\Console\ConsoleApplicationFactory;
use App\Domain\Role;
use App\Repository\PasswordResetTokenRepository;
use App\Repository\RefreshTokenRepository;
use App\Repository\UserRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AuthTestCase;

/** user:create and tokens:purge. (seed is covered by Tests\Integration\Seed\DemoSeederTest.) */
final class AuthCommandsTest extends AuthTestCase
{
    /** @param array<string, string> $input */
    private function runCommand(string $command, array $input = []): CommandTester
    {
        $tester = new CommandTester(ConsoleApplicationFactory::create($this->container)->find($command));
        $tester->execute($input);

        return $tester;
    }

    public function testUserCreateWithAPasswordCreatesAnAccountThatCanSignIn(): void
    {
        $tester = $this->runCommand('user:create', [
            '--email' => 'Ops@Example.com',
            '--name' => 'Ops Person',
            '--role' => 'admin',
            '--password' => 'Sup3r-secret-pass',
        ]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Created admin ops@example.com', $tester->getDisplay());
        self::assertStringNotContainsString('Generated password', $tester->getDisplay());
        self::assertStringNotContainsString('Sup3r-secret-pass', $tester->getDisplay());
        $user = $this->container->get(UserRepository::class)->findByEmail('ops@example.com');
        self::assertSame(Role::Admin, $user?->role);
        self::assertSame(200, $this->login('ops@example.com', 'Sup3r-secret-pass')->getStatusCode());
    }

    public function testWithoutAPasswordOneIsGeneratedAndPrintedOnce(): void
    {
        $tester = $this->runCommand('user:create', ['--email' => 'first@example.com', '--name' => 'First Admin', '--role' => 'admin']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(1, preg_match('/Generated password \(shown once, store it now\): (\S+)/', $tester->getDisplay(), $matches));
        self::assertSame(1, substr_count($tester->getDisplay(), $matches[1]));
        self::assertGreaterThanOrEqual(16, strlen($matches[1]));
        self::assertSame(200, $this->login('first@example.com', $matches[1])->getStatusCode(), 'the generated password satisfies the policy and works');
    }

    public function testTheRoleDefaultsToUser(): void
    {
        $this->runCommand('user:create', ['--email' => 'plain@example.com', '--name' => 'Plain', '--password' => 'Sup3r-secret-pass']);

        self::assertSame(Role::User, $this->container->get(UserRepository::class)->findByEmail('plain@example.com')?->role);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidInput(): iterable
    {
        yield 'no options' => [[], 'email'];
        yield 'bad email' => [['--email' => 'nope', '--name' => 'X'], 'email'];
        yield 'missing name' => [['--email' => 'a@example.com'], 'name'];
        yield 'unknown role' => [['--email' => 'a@example.com', '--name' => 'X', '--role' => 'root'], 'role'];
        yield 'weak password' => [['--email' => 'a@example.com', '--name' => 'X', '--password' => 'weak'], 'password'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputFailsAndCreatesNothing(array $input, string $field): void
    {
        $tester = $this->runCommand('user:create', $input);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString($field . ':', $tester->getDisplay());
        self::assertSame(0, $this->countRows('users'));
    }

    public function testADuplicateEmailFails(): void
    {
        $this->users()->create('taken@example.com');

        $tester = $this->runCommand('user:create', ['--email' => 'taken@example.com', '--name' => 'X', '--password' => 'Sup3r-secret-pass']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('already exists', $tester->getDisplay());
    }

    public function testTokensPurgeDeletesOnlyWhatIsPastItsGracePeriodAndPrintsCounts(): void
    {
        $user = $this->users()->create();
        $refresh = $this->container->get(RefreshTokenRepository::class);
        $reset = $this->container->get(PasswordResetTokenRepository::class);
        $at = static fn (string $time): \DateTimeImmutable => new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
        $family = $at('2026-12-27 10:00:00');
        $refresh->insert($user->id, 'a', str_repeat('1', 64), $at('2026-11-10 10:00:00'), $at('2026-11-17 10:00:00'), $family);
        $refresh->insert($user->id, 'b', str_repeat('2', 64), $at('2026-11-20 10:00:00'), $at('2026-11-26 09:00:00'), $family);
        $refresh->insert($user->id, 'd', str_repeat('6', 64), $at('2026-11-20 10:00:00'), $at('2026-11-26 12:00:00'), $family);
        $refresh->insert($user->id, 'c', str_repeat('3', 64), $at('2026-11-27 09:00:00'), $at('2026-12-04 09:00:00'), $family);
        $reset->insert($user->id, str_repeat('4', 64), $at('2026-11-20 10:00:00'), $at('2026-11-20 11:00:00'));
        $reset->insert($user->id, str_repeat('5', 64), $at('2026-11-27 09:30:00'), $at('2026-11-27 10:30:00'));
        $this->pdo->exec("INSERT INTO rate_limits (bucket, subject_hash, window_start, hits) VALUES ('global', '" . str_repeat('a', 64) . "', 1, 3)");
        $recentWindow = $this->clock->now()->getTimestamp() - 60;
        $recent = "INSERT INTO rate_limits (bucket, subject_hash, window_start, hits) VALUES ('global', '" . str_repeat('b', 64) . "', {$recentWindow}, 3)";
        $this->pdo->exec($recent);

        $tester = $this->runCommand('tokens:purge');

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 2 expired refresh tokens.', $tester->getDisplay());
        self::assertStringContainsString('Deleted 1 expired or used password reset tokens.', $tester->getDisplay());
        self::assertStringContainsString('Deleted 1 old rate-limit windows.', $tester->getDisplay());
        self::assertSame(2, $this->countRows('refresh_tokens'), 'the one that expired 22 hours ago and the live one stay');
        self::assertSame(1, $this->countRows('password_reset_tokens'));
        self::assertSame(1, $this->countRows('rate_limits'));
    }
}
