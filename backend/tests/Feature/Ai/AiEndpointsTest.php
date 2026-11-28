<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use Tests\Support\ApiTestCase;

/** The AI endpoints end to end with the heuristic provider (what phpunit.xml.dist configures: no network, no key). */
final class AiEndpointsTest extends ApiTestCase
{
    public function testEndpointsRequireAuthentication(): void
    {
        $this->assertError($this->api('GET', '/api/ai/status'), 401, 'token_missing');
        $this->assertError($this->api('POST', '/api/ai/parse-task', body: ['text' => 'x']), 401, 'token_missing');
        $this->assertError($this->api('POST', '/api/ai/suggest', body: ['title' => 'x']), 401, 'token_missing');
    }

    public function testStatusReportsTheHeuristicProvider(): void
    {
        $response = $this->api('GET', '/api/ai/status', $this->user());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['enabled' => true, 'provider' => 'heuristic', 'model' => null], $this->data($response));
    }

    public function testParseTaskReturnsANormalisedSuggestionAndSavesNothing(): void
    {
        $user = $this->user();

        $response = $this->api('POST', '/api/ai/parse-task', $user, [
            'text' => 'Pay the electricity bill by Friday, it is urgent', 'today' => '2026-11-24', 'timezone' => 'Asia/Kolkata',
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'suggestion' => [
                'title' => 'Pay the electricity bill', 'description' => null, 'priority' => 'urgent',
                'category' => 'finance', 'due_date' => '2026-11-27', 'status' => 'todo',
            ],
            'source' => 'heuristic',
        ], $this->data($response));
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM tasks'));
    }

    public function testParseTaskAcceptsTheBackwardCompatibleZoneNameBrowsersReport(): void
    {
        $response = $this->api('POST', '/api/ai/parse-task', $this->user(), [
            'text' => 'Pay the electricity bill tomorrow, urgent', 'today' => '2026-11-24', 'timezone' => 'Asia/Calcutta',
        ]);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testParseTaskResolvesTodayFromTheTimezoneHeaderWhenTheBodyHasNone(): void
    {
        // FrozenClock: 2026-11-27 10:00 UTC, which is already 2026-11-28 00:00 in Kiritimati (UTC+14).
        $response = $this->api('POST', '/api/ai/parse-task', $this->user(), ['text' => 'call mom tomorrow'], ['X-Timezone' => 'Pacific/Kiritimati']);

        self::assertSame('2026-11-29', $this->data($response)['suggestion']['due_date']);
    }

    public function testParseTaskValidatesItsBody(): void
    {
        $user = $this->user();

        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, []), 422, 'validation_failed', ['text']);
        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, ['text' => '   ']), 422, 'validation_failed');
        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, ['text' => str_repeat('a', 2001)]), 422, 'validation_failed');
        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, ['text' => ['x']]), 422, 'validation_failed');
        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, ['text' => 'ok', 'today' => '2026-13-45']), 422, 'validation_failed');
        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, ['text' => 'ok', 'timezone' => 'Mars/Olympus']), 422, 'validation_failed');
    }

    public function testSuggestReturnsPriorityCategoryAndRationale(): void
    {
        $response = $this->api('POST', '/api/ai/suggest', $this->user(), [
            'title' => 'Renew car insurance before it lapses', 'description' => 'Policy expires on the 30th, important.',
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'priority' => 'high',
            'category' => 'finance',
            'rationale' => 'Matched "insurance" which suggests finance and "important" which suggests high priority.',
            'source' => 'heuristic',
        ], $this->data($response));
    }

    public function testSuggestValidatesItsBody(): void
    {
        $user = $this->user();

        $this->assertError($this->api('POST', '/api/ai/suggest', $user, []), 422, 'validation_failed', ['title']);
        $this->assertError($this->api('POST', '/api/ai/suggest', $user, ['title' => str_repeat('a', 201)]), 422, 'validation_failed');
        $this->assertError($this->api('POST', '/api/ai/suggest', $user, ['title' => 'ok', 'description' => str_repeat('a', 5001)]), 422, 'validation_failed');
    }

    public function testAiCallsAreRateLimitedPerUserButStatusIsNot(): void
    {
        $this->boot(['RATE_LIMIT_ENABLED' => 'true', 'RATE_LIMIT_AI_USER_MAX' => '2', 'RATE_LIMIT_AI_USER_WINDOW' => '3600']);
        $user = $this->user();
        $other = $this->user('Other');

        self::assertSame(200, $this->api('POST', '/api/ai/parse-task', $user, ['text' => 'a'])->getStatusCode());
        self::assertSame(200, $this->api('POST', '/api/ai/suggest', $user, ['title' => 'a'])->getStatusCode());
        $limited = $this->api('POST', '/api/ai/parse-task', $user, ['text' => 'a']);

        $this->assertError($limited, 429, 'too_many_requests');
        self::assertNotSame('', $limited->getHeaderLine('Retry-After'));
        self::assertSame(200, $this->api('GET', '/api/ai/status', $user)->getStatusCode());
        self::assertSame(200, $this->api('POST', '/api/ai/parse-task', $other, ['text' => 'a'])->getStatusCode());
    }

    public function testClaudeForcedWithoutAKeyAnswers503(): void
    {
        $this->boot(['AI_PROVIDER' => 'claude', 'ANTHROPIC_API_KEY' => '']);
        $user = $this->user();

        $status = $this->api('GET', '/api/ai/status', $user);
        self::assertSame(['enabled' => false, 'provider' => 'claude', 'model' => null], $this->data($status));
        $this->assertError($this->api('POST', '/api/ai/parse-task', $user, ['text' => 'x']), 503, 'ai_unavailable');
        $this->assertError($this->api('POST', '/api/ai/suggest', $user, ['title' => 'x']), 503, 'ai_unavailable');
    }
}
