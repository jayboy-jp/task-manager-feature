<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/** Internal: a unique-key violation on users.email. AuthService maps it to ConflictException. */
final class EmailTakenException extends RuntimeException
{
}
