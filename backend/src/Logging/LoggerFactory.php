<?php

declare(strict_types=1);

namespace App\Logging;

use App\Config\AppSettings;
use App\Config\LogSettings;
use App\Support\RequestContext;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Log\LoggerInterface;

/**
 * Builds the application logger: one stream handler on stderr (what Docker and PHP-FPM collect), request
 * correlation fields on every record, and secrets scrubbed from the context.
 */
final class LoggerFactory
{
    public static function create(LogSettings $settings, AppSettings $app, RequestContext $context): LoggerInterface
    {
        // APP_DEBUG only lowers the threshold; it never changes what an HTTP response contains.
        $level = $app->debug ? Level::Debug : match ($settings->level) {
            'debug' => Level::Debug,
            'info' => Level::Info,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            default => Level::Error,
        };

        $handler = new StreamHandler('php://stderr', $level);
        // Unexpected exceptions are logged with their trace (and only there, never in a response).
        $handler->setFormatter(
            $settings->format === LogSettings::FORMAT_JSON
                ? (new JsonFormatter())->includeStacktraces()
                : (new LineFormatter(null, null, false, true))->includeStacktraces(),
        );

        return new Logger('app', [$handler], [new RedactingProcessor(), new RequestContextProcessor($context)]);
    }
}
