<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\Pagination;
use App\Repository\AuditLogFilter;
use App\Repository\AuditLogRepository;

/**
 * Read side of the audit log. Writing goes through AuditLogger, inside the transaction of the
 * change it records, so this class deliberately has no write method (the log is append-only).
 */
final class AuditLogService
{
    public function __construct(private readonly AuditLogRepository $entries)
    {
    }

    public function search(AuditLogFilter $filter, Pagination $pagination): AuditLogPage
    {
        // Count first: a page beyond the end then skips the second query entirely.
        $total = $this->entries->count($filter);
        if ($total === 0 || $pagination->offset() >= $total) {
            return new AuditLogPage([], $total);
        }

        return new AuditLogPage($this->entries->search($filter, $pagination), $total);
    }
}
