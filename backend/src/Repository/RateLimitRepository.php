<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/** Storage for fixed-window counters (migration 0005). The window arithmetic lives in RateLimiter. */
final class RateLimitRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Atomically increments the counter and returns the new value.
     *
     * LAST_INSERT_ID(expr) stores `expr` as the connection's "last insert id", so the
     * follow-up SELECT reads exactly the value this statement produced even when other
     * requests increment the same row concurrently (a plain SELECT would race).
     */
    public function hit(string $bucket, string $subjectHash, int $windowStart): int
    {
        $upsert = $this->pdo->prepare(
            'INSERT INTO rate_limits (bucket, subject_hash, window_start, hits)
             VALUES (:bucket, :subject_hash, :window_start, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)'
        );
        $upsert->execute([
            'bucket' => $bucket,
            'subject_hash' => $subjectHash,
            'window_start' => $windowStart,
        ]);

        $counter = $this->pdo->prepare('SELECT LAST_INSERT_ID()');
        $counter->execute();

        return (int) $counter->fetchColumn();
    }

    public function clear(string $bucket, string $subjectHash, int $windowStart): void
    {
        $this->pdo->prepare(
            'DELETE FROM rate_limits WHERE bucket = :bucket AND subject_hash = :subject_hash AND window_start = :window_start'
        )->execute([
            'bucket' => $bucket,
            'subject_hash' => $subjectHash,
            'window_start' => $windowStart,
        ]);
    }

    /** Deletes every window that started before `$olderThan` (unix seconds). Returns the rows removed. */
    public function purge(int $olderThan): int
    {
        $statement = $this->pdo->prepare('DELETE FROM rate_limits WHERE window_start < :older_than');
        $statement->execute(['older_than' => $olderThan]);

        return $statement->rowCount();
    }
}
