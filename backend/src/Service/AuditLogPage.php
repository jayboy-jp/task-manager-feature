<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\AuditEntry;

/**
 * One page of the audit log, newest first.
 */
final readonly class AuditLogPage
{
    /**
     * @param list<AuditEntry> $entries
     * @param int              $total   entries matching the filters, before pagination
     */
    public function __construct(
        public array $entries,
        public int $total,
    ) {
    }
}
