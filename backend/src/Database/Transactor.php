<?php

declare(strict_types=1);

namespace App\Database;

use LogicException;
use PDO;
use Throwable;

/**
 * Runs a unit of work in one database transaction. Only services open transactions; repositories never do,
 * so they can be composed inside the caller's.
 */
final class Transactor
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Commits when $work returns, rolls back and rethrows when it throws.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws LogicException when called inside a transaction: nesting is a design error here, not a feature
     */
    public function run(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Transactor::run() is not re-entrant: a transaction is already open.');
        }

        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            $this->rollBack();

            throw $e;
        }
    }

    /** A failed commit (or an implicit commit by DDL) may already have ended the transaction. */
    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
