<?php

declare(strict_types=1);

namespace App\Ai;

use Anthropic\Client;
use App\Config\AiSettings;
use GuzzleHttp\Client as HttpClient;
use Psr\Log\LoggerInterface;

/** Builds the provider selection of docs/architecture.md, section 7.1, from AI_PROVIDER and ANTHROPIC_API_KEY. */
final class AiProviderFactory
{
    private const CONNECT_TIMEOUT_SECONDS = 5;

    public function __construct(
        private readonly AiSettings $settings,
        private readonly HeuristicTaskAssistant $heuristic,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function select(): AiProviderSelection
    {
        $hasKey = $this->settings->apiKey !== null && $this->settings->apiKey !== '';

        return match (true) {
            $this->settings->provider === AiSettings::PROVIDER_HEURISTIC || !$hasKey && $this->settings->provider === AiSettings::PROVIDER_AUTO
                => new AiProviderSelection($this->heuristic, null, 'heuristic', true, null),
            // Forced to Claude without a key: nothing can answer, and the status says so.
            !$hasKey => new AiProviderSelection(null, null, 'claude', false, null),
            default => new AiProviderSelection(
                new ClaudeTaskAssistant(self::client($this->settings), $this->settings->model, $this->logger),
                $this->settings->provider === AiSettings::PROVIDER_AUTO ? $this->heuristic : null,
                'claude',
                true,
                $this->settings->model,
            ),
        };
    }

    /**
     * The SDK client. The Guzzle transporter enforces the timeout (the SDK's own option is advisory) and returns 4xx
     * and 5xx responses instead of throwing, so the SDK can map them to its typed exceptions. $baseUrl is for tests.
     */
    public static function client(AiSettings $settings, ?string $baseUrl = null, int $maxRetries = 1): Client
    {
        return new Client(
            apiKey: $settings->apiKey,
            baseUrl: $baseUrl,
            requestOptions: [
                'timeout' => (float) $settings->timeoutSeconds,
                'maxRetries' => $maxRetries,
                'transporter' => new HttpClient([
                    'timeout' => $settings->timeoutSeconds,
                    'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                    'http_errors' => false,
                ]),
            ],
        );
    }
}
