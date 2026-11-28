<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/** Internal: the access token is malformed, forged, or has wrong claims. AuthMiddleware maps it to 401. */
final class TokenInvalidException extends RuntimeException
{
}
