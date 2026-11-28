<?php

declare(strict_types=1);

namespace App\Database;

use RuntimeException;

/** A migration cannot be applied (lock timeout, changed checksum, SQL error). */
final class MigrationException extends RuntimeException
{
}
