<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/** Internal: the access token was well-formed and correctly signed but is past its expiry. AuthMiddleware maps it to 401. */
final class TokenExpiredException extends RuntimeException
{
}
