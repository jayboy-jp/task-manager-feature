<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * Something that can turn text into task attributes. The returned arrays are UNTRUSTED: AiService passes every
 * one of them through SuggestionNormalizer before it reaches a client.
 */
interface TaskAssistant
{
    /**
     * @return array<array-key, mixed> keys title, description, priority, category, due_date, status
     *
     * @throws AiUnavailableException when the provider fails or answers with something unusable
     */
    public function parseTask(ParseTaskRequest $request): array;

    /**
     * @return array<array-key, mixed> keys priority, category, rationale
     *
     * @throws AiUnavailableException
     */
    public function suggest(SuggestRequest $request): array;

    /** `claude` or `heuristic`, as reported in the API responses. */
    public function source(): string;

    /** The model id for `claude`, null for the heuristic. */
    public function model(): ?string;
}
