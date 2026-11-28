<?php

declare(strict_types=1);

namespace App\Http\Middleware;

/** Who a RateLimitMiddleware counts requests for. */
enum RateLimitSubject
{
    /** The client address (anonymous endpoints). */
    case Ip;
    /** The authenticated user (the route has AuthMiddleware before the limiter). */
    case User;
    /** The authenticated user when there is one, the address otherwise. */
    case UserOrIp;
}
