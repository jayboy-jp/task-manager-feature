<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\IntegrationTestCase;

final class HealthTest extends IntegrationTestCase
{
    public function testReportsOkThroughTheFullPipeline(): void
    {
        $response = $this->request('GET', '/api/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            ['data' => ['status' => 'ok', 'version' => '1.0.0', 'time' => '2026-11-27T10:00:00Z', 'checks' => ['database' => 'ok']]],
            $this->json($response),
        );
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $response->getHeaderLine('X-Request-Id'));
    }

    public function testNeedsNoAuthentication(): void
    {
        self::assertSame(200, $this->request('GET', '/api/health', ['Authorization' => 'Bearer garbage'])->getStatusCode());
    }

    public function testRejectsOtherMethodsWithTheErrorEnvelope(): void
    {
        $response = $this->request('POST', '/api/health');

        $this->assertError($response, 405, 'method_not_allowed');
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public function testAnUnreachableDatabaseIsA503EnvelopeNotAStackTrace(): void
    {
        // Port 1 refuses the connection immediately.
        $this->boot(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $response = $this->request('GET', '/api/health');

        $this->assertError($response, 503, 'service_unavailable');
        self::assertStringNotContainsString('SQLSTATE', (string) $response->getBody());
        self::assertStringNotContainsString('127.0.0.1', (string) $response->getBody());
        self::assertTrue($this->logs->hasErrorThatContains('database.unreachable'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }
}
