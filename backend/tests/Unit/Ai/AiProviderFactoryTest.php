<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Ai\AiProviderFactory;
use App\Ai\ClaudeTaskAssistant;
use App\Ai\HeuristicTaskAssistant;
use App\Config\AiSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The provider table of docs/architecture.md, section 7.1, row by row. */
final class AiProviderFactoryTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, string, bool, bool, bool}> provider, key, reported provider, enabled, primary is Claude, has fallback */
    public static function table(): iterable
    {
        yield 'auto with key' => ['auto', 'sk-x', 'claude', true, true, true];
        yield 'auto without key' => ['auto', null, 'heuristic', true, false, false];
        yield 'auto with blank key' => ['auto', '', 'heuristic', true, false, false];
        yield 'claude with key' => ['claude', 'sk-x', 'claude', true, true, false];
        yield 'claude without key' => ['claude', null, 'claude', false, false, false];
        yield 'heuristic with key' => ['heuristic', 'sk-x', 'heuristic', true, false, false];
        yield 'heuristic without key' => ['heuristic', null, 'heuristic', true, false, false];
    }

    #[DataProvider('table')]
    public function testSelection(string $provider, ?string $key, string $reported, bool $enabled, bool $claudePrimary, bool $hasFallback): void
    {
        $factory = new AiProviderFactory(new AiSettings($provider, $key, 'claude-opus-5-5', 20), new HeuristicTaskAssistant(), new NullLogger());

        $selection = $factory->select();

        self::assertSame($reported, $selection->provider);
        self::assertSame($enabled, $selection->enabled);
        self::assertSame($claudePrimary, $selection->primary instanceof ClaudeTaskAssistant);
        self::assertSame($hasFallback, $selection->fallback instanceof HeuristicTaskAssistant);
        self::assertSame($reported === 'claude' && $enabled ? 'claude-opus-5-5' : null, $selection->model);
        if ($reported === 'heuristic') {
            self::assertInstanceOf(HeuristicTaskAssistant::class, $selection->primary);
        }
    }
}
