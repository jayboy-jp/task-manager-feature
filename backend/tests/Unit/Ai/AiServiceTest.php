<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Ai\AiProviderFactory;
use App\Ai\AiProviderSelection;
use App\Ai\AiService;
use App\Ai\AiUnavailableException;
use App\Ai\ClaudeTaskAssistant;
use App\Ai\HeuristicTaskAssistant;
use App\Ai\ParseTaskRequest;
use App\Ai\SuggestionNormalizer;
use App\Ai\SuggestRequest;
use App\Ai\TaskAssistant;
use App\Config\AiSettings;
use App\Support\RequestContext;
use DateTimeZone;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAnthropicServer;
use Tests\Support\FrozenClock;

final class AiServiceTest extends TestCase
{
    private TestHandler $logs;
    private RequestContext $context;

    protected function setUp(): void
    {
        $this->logs = new TestHandler();
        $this->context = new RequestContext();
    }

    private function service(AiProviderSelection $selection): AiService
    {
        return new AiService($selection, new SuggestionNormalizer(), new FrozenClock(), $this->context, new Logger('test', [$this->logs]));
    }

    private function failing(): TaskAssistant
    {
        return new class implements TaskAssistant {
            public function parseTask(ParseTaskRequest $request): array
            {
                throw new AiUnavailableException();
            }

            public function suggest(SuggestRequest $request): array
            {
                throw new AiUnavailableException();
            }

            public function source(): string
            {
                return 'claude';
            }

            public function model(): string
            {
                return 'claude-opus-5-5';
            }
        };
    }

    public function testHeuristicProviderAnswersOffline(): void
    {
        $service = $this->service(new AiProviderSelection(new HeuristicTaskAssistant(), null, 'heuristic', true, null));

        $result = $service->parseTask('remind me to call mom tomorrow', '2026-11-24', null);

        self::assertSame('Call mom', $result->title);
        self::assertSame('2026-11-25', $result->dueDate);
        self::assertSame('heuristic', $result->source);
        self::assertNull($result->model);
    }

    public function testTodayDefaultsToTheViewersDayInTheBodyZoneThenTheHeaderZoneThenUtc(): void
    {
        // FrozenClock is 2026-11-27 10:00 UTC: 2026-11-27 in UTC, 2026-11-27 15:30 in Kolkata, 2026-11-28 00:00 in Kiritimati.
        $service = $this->service(new AiProviderSelection(new HeuristicTaskAssistant(), null, 'heuristic', true, null));

        self::assertSame('2026-11-27', $service->parseTask('call mom today', null, null)->dueDate);

        $this->context->timezone = new DateTimeZone('Pacific/Kiritimati');
        self::assertSame('2026-11-28', $service->parseTask('call mom today', null, null)->dueDate);
        self::assertSame('2026-11-27', $service->parseTask('call mom today', null, new DateTimeZone('Asia/Kolkata'))->dueDate);
        self::assertSame('2026-11-20', $service->parseTask('call mom today', '2026-11-20', null)->dueDate);
    }

    public function testAutoFallsBackToTheHeuristicWithAWarning(): void
    {
        $service = $this->service(new AiProviderSelection($this->failing(), new HeuristicTaskAssistant(), 'claude', true, 'claude-opus-5-5'));

        $result = $service->parseTask('pay rent tomorrow', '2026-11-24', null);

        self::assertSame('heuristic', $result->source);
        self::assertNull($result->model);
        self::assertCount(1, $result->warnings);
        self::assertStringContainsString('offline parser', $result->warnings[0]);
        self::assertSame('finance', $result->category?->value);

        $suggestion = $service->suggest('Pay rent', null);
        self::assertSame('heuristic', $suggestion->source);
        self::assertCount(1, $suggestion->warnings);
        self::assertTrue($this->logs->hasNoticeThatContains('using the heuristic fallback'));
    }

    public function testForcedClaudeFailsWith503AndNoFallback(): void
    {
        $service = $this->service(new AiProviderSelection($this->failing(), null, 'claude', true, 'claude-opus-5-5'));

        $this->expectException(AiUnavailableException::class);
        $service->parseTask('pay rent', null, null);
    }

    public function testForcedClaudeWithoutAKeyIsUnavailable(): void
    {
        $service = $this->service(new AiProviderSelection(null, null, 'claude', false, null));

        self::assertSame(['enabled' => false, 'provider' => 'claude', 'model' => null], $service->status());
        $this->expectException(AiUnavailableException::class);
        $service->suggest('Pay rent', null);
    }

    public function testAnUnusableClaudeAnswerAlsoTriggersTheFallback(): void
    {
        $server = new FakeAnthropicServer();
        try {
            $server->respondWithText('not json at all');
            $settings = new AiSettings(AiSettings::PROVIDER_AUTO, 'sk-test', 'claude-opus-5-5', 5);
            $claude = new ClaudeTaskAssistant(AiProviderFactory::client($settings, $server->baseUrl(), 0), 'claude-opus-5-5', new Logger('t'));
            $service = $this->service(new AiProviderSelection($claude, new HeuristicTaskAssistant(), 'claude', true, 'claude-opus-5-5'));

            $result = $service->parseTask('buy groceries', '2026-11-24', null);

            self::assertSame('heuristic', $result->source);
            self::assertSame('Buy groceries', $result->title);
        } finally {
            $server->stop();
        }
    }

    public function testClaudeAnswerIsNormalisedBeforeItIsReturned(): void
    {
        $server = new FakeAnthropicServer();
        try {
            $server->respondWithText(
                '{"title":"Pay bill.","description":"","priority":"CRITICAL","category":"finance","due_date":"2026-02-31","status":"todo","admin":true}',
            );
            $settings = new AiSettings(AiSettings::PROVIDER_CLAUDE, 'sk-test', 'claude-opus-5-5', 5);
            $claude = new ClaudeTaskAssistant(AiProviderFactory::client($settings, $server->baseUrl(), 0), 'claude-opus-5-5', new Logger('t'));
            $service = $this->service(new AiProviderSelection($claude, null, 'claude', true, 'claude-opus-5-5'));

            $result = $service->parseTask('pay the bill', '2026-11-24', null);

            self::assertSame('claude', $result->source);
            self::assertSame('Pay bill', $result->title);
            self::assertNull($result->description);
            self::assertSame('medium', $result->priority->value);
            self::assertNull($result->dueDate);
            self::assertCount(2, $result->warnings);
        } finally {
            $server->stop();
        }
    }
}
