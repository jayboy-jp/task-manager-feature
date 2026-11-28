<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\AuditAction;
use App\Http\Pagination;
use App\Http\Presenter\AuditLogPresenter;
use App\Http\Responder;
use App\Repository\AuditLogFilter;
use App\Service\AuditLogService;
use App\Validation\Validator;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Read-only view of the audit log for administrators.
 */
final class AuditLogController
{
    private const array ENTITY_TYPES = ['user', 'task', 'auth'];
    private const string DATE = '/^\d{4}-\d{2}-\d{2}$/';
    private const string DATE_TIME = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    public function __construct(
        private readonly AuditLogService $service,
        private readonly AuditLogPresenter $presenter,
        private readonly Responder $responder,
    ) {
    }

    /**
     * @param array<string, string> $args
     */
    public function index(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $query = Validator::forQuery($request->getQueryParams());

        $entityType = $query->string('entity_type', 1, 32, required: false, nullable: true);
        if ($entityType !== null && !in_array($entityType, self::ENTITY_TYPES, true)) {
            $query->fail('entity_type', 'Must be one of: ' . implode(', ', self::ENTITY_TYPES) . '.');
            $entityType = null;
        }

        $from = $this->instant($query, 'from', false);
        $toExclusive = $this->instant($query, 'to', true);
        if ($from !== null && $toExclusive !== null && $toExclusive <= $from) {
            $query->fail('to', 'Must not be before "from".');
        }

        $filter = new AuditLogFilter(
            $query->int('actor_id'),
            $query->enum('action', AuditAction::class),
            $entityType,
            $from,
            $toExclusive,
        );
        $pagination = Pagination::fromQuery($query);
        $query->throwIfInvalid();

        $page = $this->service->search($filter, $pagination);

        return $this->responder->data(
            array_map($this->presenter->present(...), $page->entries),
            $pagination->meta($page->total),
        );
    }

    /**
     * Parses a date (a whole day, UTC) or a date-time into a UTC instant. For the upper bound the
     * result is EXCLUSIVE: the day after a date, or one second after a date-time, so that both
     * forms mean "up to and including" to the caller while the SQL stays a plain `created_at < :to`.
     */
    private function instant(Validator $query, string $field, bool $upperBound): ?DateTimeImmutable
    {
        $raw = $query->string($field, 1, 40, required: false, nullable: true);
        if ($raw === null) {
            return null;
        }
        $utc = new DateTimeZone('UTC');

        if (preg_match(self::DATE, $raw) === 1) {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, $utc);
            // createFromFormat accepts 2026-02-31 and rolls it over; the round trip rejects that.
            if ($day !== false && $day->format('Y-m-d') === $raw) {
                return $upperBound ? $day->modify('+1 day') : $day;
            }
        } elseif (preg_match(self::DATE_TIME, $raw) === 1) {
            try {
                // Whole seconds only: the column has second precision and fractions would round.
                $moment = (new DateTimeImmutable($raw))->setTimezone($utc);
                $moment = $moment->setTime((int) $moment->format('H'), (int) $moment->format('i'), (int) $moment->format('s'));

                return $upperBound ? $moment->modify('+1 second') : $moment;
            } catch (\Exception) {
                // falls through to the validation message below
            }
        }

        $query->fail($field, 'Must be a date (YYYY-MM-DD) or a date-time (YYYY-MM-DDTHH:MM:SSZ).');

        return null;
    }
}
