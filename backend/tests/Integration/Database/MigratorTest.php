<?php

declare(strict_types=1);

namespace Tests\Integration\Database;

use App\Database\MigrationException;
use App\Database\Migrator;
use Tests\Support\IntegrationTestCase;

/**
 * Runs the Migrator against throwaway migration files (versions 9001+, tables migrator_probe_*) in the test
 * database, and removes every trace of them afterwards, so the real migrations are never touched.
 */
final class MigratorTest extends IntegrationTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanUp();
        $this->directory = sys_get_temp_dir() . '/tm-migrator-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    private function cleanUp(): void
    {
        $this->pdo->exec("DELETE FROM schema_migrations WHERE version LIKE '9%'");
        foreach (['migrator_probe_a', 'migrator_probe_b'] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS ' . $table);
        }
    }

    private function write(string $name, string $sql): void
    {
        file_put_contents($this->directory . '/' . $name, $sql);
    }

    private function migrator(): Migrator
    {
        return new Migrator($this->pdo, $this->directory);
    }

    public function testAppliesFilesInNumericOrderAndRecordsThem(): void
    {
        $this->write('9002_second.sql', "CREATE TABLE migrator_probe_b (id INT PRIMARY KEY);\nINSERT INTO migrator_probe_b (id) VALUES (1);\n");
        $this->write('9001_first.sql', "-- creates the first probe table\nCREATE TABLE migrator_probe_a (id INT PRIMARY KEY);\n");
        $this->write('notes.txt', 'ignored');
        $this->write('README.sql', 'ignored: no numeric prefix');

        $applied = $this->migrator()->migrate();

        self::assertSame(['9001_first', '9002_second'], $applied);
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM migrator_probe_b'));
        $row = $this->row("SELECT checksum FROM schema_migrations WHERE version = '9001_first'");
        self::assertIsArray($row);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $row['checksum']);
    }

    public function testRunningAgainDoesNothing(): void
    {
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (id INT PRIMARY KEY);\n");
        $migrator = $this->migrator();
        $migrator->migrate();

        self::assertSame([], $migrator->migrate());
        self::assertSame([], $migrator->pending());
    }

    public function testPendingAndStatusReflectWhatIsApplied(): void
    {
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (id INT PRIMARY KEY);\n");
        $migrator = $this->migrator();

        self::assertSame(['9001_first'], $migrator->pending());
        self::assertSame([['version' => '9001_first', 'applied' => false]], $migrator->status());

        $migrator->migrate();
        $this->write('9002_second.sql', "CREATE TABLE migrator_probe_b (id INT PRIMARY KEY);\n");

        self::assertSame(['9002_second'], $migrator->pending());
        self::assertSame(
            [['version' => '9001_first', 'applied' => true], ['version' => '9002_second', 'applied' => false]],
            $migrator->status(),
        );
    }

    public function testRejectsAFileChangedAfterItWasApplied(): void
    {
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (id INT PRIMARY KEY);\n");
        $this->migrator()->migrate();
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (id INT PRIMARY KEY, extra INT);\n");

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('9001_first was changed');

        $this->migrator()->migrate();
    }

    public function testLineEndingsDoNotChangeTheChecksum(): void
    {
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (\n  id INT PRIMARY KEY\n);\n");
        $this->migrator()->migrate();
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (\r\n  id INT PRIMARY KEY\r\n);\r\n");

        self::assertSame([], $this->migrator()->migrate());
    }

    public function testSplitsStatementsOnLineEndingSemicolonsAndSkipsComments(): void
    {
        $this->write('9001_first.sql', <<<'SQL'
-- header comment

CREATE TABLE migrator_probe_a (
  id   INT PRIMARY KEY,
  note VARCHAR(50) NOT NULL DEFAULT 'a;b'
-- a comment inside a statement
);

INSERT INTO migrator_probe_a (id) VALUES
  (1),
  (2);
INSERT INTO migrator_probe_a (id) VALUES (3)
SQL);

        $this->migrator()->migrate();

        self::assertSame(3, (int) $this->scalar('SELECT COUNT(*) FROM migrator_probe_a'));
        self::assertSame('a;b', $this->scalar('SELECT note FROM migrator_probe_a WHERE id = 1'));
    }

    public function testAFailingFileIsNotRecordedAndTheLockIsReleased(): void
    {
        $this->write('9001_first.sql', "CREATE TABLE migrator_probe_a (id INT PRIMARY KEY);\n");
        $this->write('9002_broken.sql', "CREATE TABLE migrator_probe_b (id INT PRIMARY KEY);\nINSERT INTO no_such_table VALUES (1);\n");

        try {
            $this->migrator()->migrate();
            self::fail('Expected a MigrationException.');
        } catch (MigrationException $e) {
            self::assertStringContainsString('9002_broken failed', $e->getMessage());
        }

        $recorded = $this->column("SELECT version FROM schema_migrations WHERE version LIKE '9%' ORDER BY version");
        self::assertSame(['9001_first'], $recorded);
        self::assertSame(1, (int) $this->scalar("SELECT IS_FREE_LOCK('tm_migrate')"));
    }

    public function testTheShippedMigrationsCreateEveryTable(): void
    {
        $tables = $this->column('SHOW TABLES');

        foreach (['roles', 'users', 'tasks', 'refresh_tokens', 'password_reset_tokens', 'audit_logs', 'rate_limits', 'schema_migrations'] as $table) {
            self::assertContains($table, $tables);
        }
        self::assertSame(2, (int) $this->scalar('SELECT COUNT(*) FROM roles'));
    }
}
