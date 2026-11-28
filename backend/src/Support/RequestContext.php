<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeZone;

/**
 * Request-scoped ambient metadata (correlation id, client address, viewer time zone, authenticated user id),
 * filled by middleware and read by audit logging, the logger and "today" computations.
 *
 * It is a mutable singleton on purpose and safe because PHP-FPM and the built-in server run one request per
 * process state. Do not run the application under a long-lived worker without resetting it.
 * The authorization subject is NEVER taken from here: services receive an explicit `User $actor`.
 */
final class RequestContext
{
    public string $requestId = '';
    public ?string $ip = null;
    public ?string $userAgent = null;
    public DateTimeZone $timezone;
    public ?int $userId = null;

    public function __construct()
    {
        $this->timezone = new DateTimeZone('UTC');
    }
}
