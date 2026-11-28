<?php

declare(strict_types=1);

namespace App\Ai;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AnthropicException;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Claude through the official SDK, using structured outputs (a JSON Schema the answer must follow) and no tools.
 *
 * The call goes through the beta messages endpoint because that is where the server-side refusal fallback lives
 * (`fallbacks: "default"`): if the model declines for policy reasons the API retries on a substitute model.
 * Opus-class models always think and reject temperature, prefill and forced tool choice, so none of those are sent;
 * `effort: low` keeps this short classification task fast and cheap.
 *
 * Failures are logged with their class, HTTP status and Anthropic request id, never the prompt, the user text or
 * the key, and surface as AiUnavailableException. What the model returned is untrusted (see SuggestionNormalizer).
 */
final class ClaudeTaskAssistant implements TaskAssistant
{
    public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Room for the model's thinking plus a small JSON object. */
    private const MAX_TOKENS = 4096;

    public function __construct(
        private readonly Client $client,
        private readonly string $model,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function parseTask(ParseTaskRequest $request): array
    {
        return $this->complete(Prompts::PARSE_TASK_SYSTEM, Prompts::parseTaskMessage($request), Prompts::PARSE_TASK_SCHEMA);
    }

    public function suggest(SuggestRequest $request): array
    {
        return $this->complete(Prompts::SUGGEST_SYSTEM, Prompts::suggestMessage($request), Prompts::SUGGEST_SCHEMA);
    }

    public function source(): string
    {
        return 'claude';
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<array-key, mixed>
     */
    private function complete(string $system, string $userContent, array $schema): array
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => $userContent]],
                model: $this->model,
                system: $system,
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (APIStatusException $e) {
            $this->logFailure('api_error', ['exception' => $e::class, 'status' => $e->status, 'request_id' => $e->getRequestID()]);
            throw new AiUnavailableException(previous: $e);
        } catch (APIConnectionException $e) {
            // Includes timeouts (APITimeoutException).
            $this->logFailure('connection_error', ['exception' => $e::class]);
            throw new AiUnavailableException(previous: $e);
        } catch (AnthropicException | JsonException $e) { // @phpstan-ignore catch.neverThrown
            // JsonException: a 200 whose body is not JSON (a proxy's HTML page); the SDK does not declare it.
            $this->logFailure('sdk_error', ['exception' => $e::class]);
            throw new AiUnavailableException(previous: $e);
        }

        // Check the stop reason before reading content: a refusal or a cut-off answer holds no usable JSON.
        if ($message->stopReason === 'refusal' || $message->stopReason === 'max_tokens') {
            $this->logFailure('stop_reason', ['stop_reason' => $message->stopReason, 'request_id' => $message->id]);
            throw new AiUnavailableException();
        }

        foreach ($message->content as $block) {
            if (!$block instanceof BetaTextBlock) {
                continue;
            }
            try {
                $decoded = json_decode($block->text, true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $this->logFailure('malformed_json', ['request_id' => $message->id]);
                throw new AiUnavailableException();
            }
            if (is_array($decoded)) {
                return $decoded;
            }
            break;
        }

        $this->logFailure('no_object', ['request_id' => $message->id]);
        throw new AiUnavailableException();
    }

    /** @param array<string, mixed> $context */
    private function logFailure(string $reason, array $context): void
    {
        $this->logger->warning('Claude call failed.', ['reason' => $reason, 'model' => $this->model] + $context);
    }
}
