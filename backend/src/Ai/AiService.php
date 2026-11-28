<?php

declare(strict_types=1);

namespace App\Ai;

use App\Support\RequestContext;
use App\Support\Time;
use Closure;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * What AiController calls. Resolves the viewer's "today", asks the selected assistant, applies the fallback policy
 * (provider `auto` falls back to the heuristic, `claude` fails with 503) and normalises every answer.
 * Nothing is persisted here.
 */
final class AiService
{
    private const FALLBACK_WARNING = 'The AI service was unavailable, so the offline parser was used. Please double-check the result.';

    public function __construct(
        private readonly AiProviderSelection $selection,
        private readonly SuggestionNormalizer $normalizer,
        private readonly ClockInterface $clock,
        private readonly RequestContext $context,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array{enabled: bool, provider: string, model: ?string} */
    public function status(): array
    {
        return ['enabled' => $this->selection->enabled, 'provider' => $this->selection->provider, 'model' => $this->selection->model];
    }

    /**
     * @param string|null $today client day (Y-m-d); defaults to today in $timezone
     * @param DateTimeZone|null $timezone the client's zone; defaults to the X-Timezone header, then UTC
     *
     * @throws AiUnavailableException
     */
    public function parseTask(string $text, ?string $today, ?DateTimeZone $timezone): ParsedTask
    {
        $zone = $timezone ?? $this->context->timezone;
        $request = new ParseTaskRequest($text, $today ?? Time::today($this->clock, $zone), $zone->getName());

        return $this->run(fn (TaskAssistant $assistant): ParsedTask => $this->normalizer->parsed(
            $assistant->parseTask($request),
            $request,
            $assistant->source(),
            $assistant->model(),
        ));
    }

    /** @throws AiUnavailableException */
    public function suggest(string $title, ?string $description): Suggestion
    {
        $request = new SuggestRequest($title, $description);

        return $this->run(fn (TaskAssistant $assistant): Suggestion => $this->normalizer->suggestion(
            $assistant->suggest($request),
            $assistant->source(),
            $assistant->model(),
        ));
    }

    /**
     * @template T of ParsedTask|Suggestion
     * @param Closure(TaskAssistant): T $attempt
     * @return T
     */
    private function run(Closure $attempt): ParsedTask|Suggestion
    {
        $primary = $this->selection->primary;
        if ($primary === null) {
            throw new AiUnavailableException('Claude is selected but no ANTHROPIC_API_KEY is configured.');
        }

        try {
            return $attempt($primary);
        } catch (AiUnavailableException $e) {
            $fallback = $this->selection->fallback;
            if ($fallback === null) {
                throw $e;
            }
            $this->logger->notice('AI provider failed, using the heuristic fallback.', ['primary' => $primary->source()]);

            /** @var T $annotated */
            $annotated = $attempt($fallback)->withWarning(self::FALLBACK_WARNING);

            return $annotated;
        }
    }
}
