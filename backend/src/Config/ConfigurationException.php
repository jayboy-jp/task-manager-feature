<?php

declare(strict_types=1);

namespace App\Config;

use RuntimeException;

/** The environment is invalid or unsafe. The message names the offending variable and never prints its value. */
final class ConfigurationException extends RuntimeException
{
}
