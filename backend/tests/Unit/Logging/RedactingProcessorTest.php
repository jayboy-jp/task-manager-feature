<?php

declare(strict_types=1);

namespace Tests\Unit\Logging;

use App\Logging\RedactingProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class RedactingProcessorTest extends TestCase
{
    public function testCredentialKeysAreRedactedAtAnyDepthAndCase(): void
    {
        $record = new LogRecord(new DateTimeImmutable(), 'app', Level::Info, 'x', [
            'password' => 'hunter2',
            'Authorization' => 'Bearer abc',
            'refresh_token' => 'r',
            'nested' => ['Cookie' => 'a=b', 'client_secret' => 's', 'API_KEY' => 'k', 'safe' => 'visible'],
            'email' => 'a@example.test',
        ]);

        $context = (new RedactingProcessor())($record)->context;

        self::assertSame('[redacted]', $context['password']);
        self::assertSame('[redacted]', $context['Authorization']);
        self::assertSame('[redacted]', $context['refresh_token']);
        self::assertSame(['Cookie' => '[redacted]', 'client_secret' => '[redacted]', 'API_KEY' => '[redacted]', 'safe' => 'visible'], $context['nested']);
        self::assertSame('a@example.test', $context['email']);
    }
}
