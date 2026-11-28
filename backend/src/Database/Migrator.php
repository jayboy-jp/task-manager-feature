<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;

/**
 * Applies migrations/NNNN_name.sql files once, in numeric order, and records them in schema_migrations.
 *
 * File contract (also stated in the header of 0001): a statement ends with `;` at the end of a line, and
 * semicolons never occur inside comments or string literals. There are no DELIMITER blocks, so the splitter
 * is a plain line scanner. A GET_LOCK advisory lock makes parallel starts safe (replicas booting together):
 * the second one waits, then finds everything applied.
 *
 * MySQL DDL is not transactional, so a file that fails halfway is not recorded and is simply run again after
 * the fix: every statement in the shipped migrations is idempotent (IF NOT EXISTS, no-op upserts).
 */
final class Migrator
{
    private const LOCK_NAME = 'tm_migrate';
    private const LOCK_TIMEOUT_SECONDS = 30;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /** @return list<string> versions (file names without .sql) not yet applied, in order */
    public function pending(): array
    {
        $this->ensureTable();
        $applied = $this->appliedChecksums();

        return array_values(array_diff(array_keys($this->files()), array_keys($applied)));
    }

    /**
     * @return list<string> the versions applied by this call
     * @throws MigrationException
     */
    public function migrate(): array
    {
        $this->ensureTable();
        $this->acquireLock();

        try {
            // Read after the lock: a concurrent migrator may have applied some versions while we waited.
            $applied = $this->appliedChecksums();
            $done = [];
            foreach ($this->files() as $version => $path) {
                $checksum = $this->checksum($path);
                if (isset($applied[$version])) {
                    if ($applied[$version] !== $checksum) {
                        throw new MigrationException(sprintf(
                            'Migration %s was changed after it was applied. Write a new migration instead of editing an applied one.',
                            $version,
                        ));
                    }
                    continue;
                }

                $this->apply($version, $path, $checksum);
                $done[] = $version;
            }

            return $done;
        } finally {
            $this->pdo->query(sprintf("SELECT RELEASE_LOCK('%s')", self::LOCK_NAME));
        }
    }

    /** @return list<array{version: string, applied: bool}> */
    public function status(): array
    {
        $this->ensureTable();
        $applied = $this->appliedChecksums();

        $rows = [];
        foreach (array_keys($this->files()) as $version) {
            $rows[] = ['version' => $version, 'applied' => isset($applied[$version])];
        }

        return $rows;
    }

    private function apply(string $version, string $path, string $checksum): void
    {
        try {
            foreach ($this->statements($this->read($path)) as $sql) {
                $this->pdo->exec($sql);
            }
        } catch (PDOException $e) {
            throw new MigrationException(sprintf('Migration %s failed: %s', $version, $e->getMessage()), 0, $e);
        }

        $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (:version, :checksum)');
        $stmt->execute(['version' => $version, 'checksum' => $checksum]);
    }

    private function ensureTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . ' version VARCHAR(190) NOT NULL,'
            . ' checksum CHAR(64) NOT NULL,'
            . ' applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' PRIMARY KEY (version)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );
    }

    private function acquireLock(): void
    {
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(:name, :timeout)');
        $stmt->execute(['name' => self::LOCK_NAME, 'timeout' => self::LOCK_TIMEOUT_SECONDS]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw new MigrationException('Could not acquire the migration lock: another migration is still running.');
        }
    }

    /** @return array<string, string> version => checksum */
    private function appliedChecksums(): array
    {
        $statement = $this->pdo->prepare('SELECT version, checksum FROM schema_migrations');
        $statement->execute();

        /** @var array<string, string> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_KEY_PAIR);

        return $rows;
    }

    /** @return array<string, string> version => absolute path, ordered by version */
    private function files(): array
    {
        $paths = glob(rtrim($this->directory, '/') . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [];
        sort($paths);

        $files = [];
        foreach ($paths as $path) {
            $files[basename($path, '.sql')] = $path;
        }

        return $files;
    }

    /** Line endings are normalised so the checksum is the same for a CRLF checkout on Windows. */
    private function read(string $path): string
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new MigrationException(sprintf('Cannot read migration file %s.', $path));
        }

        return str_replace("\r\n", "\n", $sql);
    }

    private function checksum(string $path): string
    {
        return hash('sha256', $this->read($path));
    }

    /** @return list<string> */
    private function statements(string $sql): array
    {
        $statements = [];
        $current = '';
        foreach (explode("\n", $sql) as $line) {
            $trimmed = trim($line);
            if ($current === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                continue;
            }

            $current .= $line . "\n";
            if (str_ends_with($trimmed, ';')) {
                $statements[] = $current;
                $current = '';
            }
        }
        if (trim($current) !== '') {
            $statements[] = $current;
        }

        return $statements;
    }
}
