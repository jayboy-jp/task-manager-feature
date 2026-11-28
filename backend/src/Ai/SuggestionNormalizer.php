<?php

declare(strict_types=1);

namespace App\Ai;

use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use BackedEnum;

/**
 * Validates and clamps whatever an assistant returned (docs/architecture.md, section 7.4). The model is never
 * trusted: unknown keys are dropped, enums are checked, lengths are cut, dates must be real. Problems that the
 * user should double-check become warnings; output that is not an object at all is a failure of the provider.
 */
final class SuggestionNormalizer
{
    private const TITLE_FALLBACK_LENGTH = 80;
    private const TITLE_MAX = 200;
    private const DESCRIPTION_MAX = 5000;
    private const RATIONALE_MAX = 300;
    private const ECHO_MAX = 30;
    private const DEFAULT_RATIONALE = 'Suggested from the task title and description.';

    /**
     * @throws AiUnavailableException when $raw is not an array
     */
    public function parsed(mixed $raw, ParseTaskRequest $request, string $source, ?string $model): ParsedTask
    {
        $data = $this->object($raw);
        $warnings = [];

        $title = $this->line($data['title'] ?? null);
        if ($title === '') {
            $title = mb_substr($this->line($request->text), 0, self::TITLE_FALLBACK_LENGTH);
        }
        $title = rtrim($title, ". \t");
        if (mb_strlen($title) > self::TITLE_MAX) {
            $title = rtrim(mb_substr($title, 0, self::TITLE_MAX));
            $warnings[] = 'Title was shortened to ' . self::TITLE_MAX . ' characters.';
        }

        $description = $this->block($data['description'] ?? null);
        if ($description !== null && mb_strlen($description) > self::DESCRIPTION_MAX) {
            $description = rtrim(mb_substr($description, 0, self::DESCRIPTION_MAX));
            $warnings[] = 'Description was shortened to ' . self::DESCRIPTION_MAX . ' characters.';
        }

        $dueDate = $this->date($data['due_date'] ?? null, $warnings);
        if ($dueDate !== null && $dueDate < $request->today) {
            $warnings[] = 'The suggested due date is in the past.';
        }

        return new ParsedTask(
            title: $title,
            description: $description,
            priority: $this->enum($data, 'priority', TaskPriority::class, $warnings) ?? TaskPriority::Medium,
            category: $this->enum($data, 'category', TaskCategory::class, $warnings),
            dueDate: $dueDate,
            status: $this->enum($data, 'status', TaskStatus::class, $warnings) ?? TaskStatus::Todo,
            source: $source,
            model: $model,
            warnings: $warnings,
        );
    }

    /**
     * @throws AiUnavailableException when $raw is not an array
     */
    public function suggestion(mixed $raw, string $source, ?string $model): Suggestion
    {
        $data = $this->object($raw);
        $warnings = [];

        $rationale = mb_substr($this->line($data['rationale'] ?? null), 0, self::RATIONALE_MAX);

        return new Suggestion(
            priority: $this->enum($data, 'priority', TaskPriority::class, $warnings) ?? TaskPriority::Medium,
            category: $this->enum($data, 'category', TaskCategory::class, $warnings),
            rationale: $rationale === '' ? self::DEFAULT_RATIONALE : $rationale,
            source: $source,
            model: $model,
            warnings: $warnings,
        );
    }

    /** @return array<array-key, mixed> */
    private function object(mixed $raw): array
    {
        if (!is_array($raw) || array_is_list($raw) && $raw !== []) {
            throw new AiUnavailableException('The AI service returned an unusable answer.');
        }

        return $raw;
    }

    /** Single-line text: control characters removed, whitespace collapsed, trimmed. Anything but a string is empty. */
    private function line(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return '';
        }

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\P{C}\s]/u', '', $value) ?? '') ?? '');
    }

    /** Multi-line text: control characters other than line breaks and tabs removed, trimmed, empty is null. */
    private function block(mixed $value): ?string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        $clean = trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $value)) ?? '');

        return $clean === '' ? null : $clean;
    }

    /** @param list<string> $warnings */
    private function date(mixed $value, array &$warnings): ?string
    {
        if ($value === null) {
            return null;
        }
        if (
            is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 1970 && (int) $m[1] <= 2100
        ) {
            return $value;
        }
        $warnings[] = 'Ignored an invalid due date.';

        return null;
    }

    /**
     * @template T of BackedEnum
     * @param array<array-key, mixed> $data
     * @param class-string<T> $enum
     * @param list<string> $warnings
     * @return T|null
     */
    private function enum(array $data, string $field, string $enum, array &$warnings): ?BackedEnum
    {
        $value = $data[$field] ?? null;
        if ($value === null) {
            return null;
        }
        $case = is_string($value) ? $enum::tryFrom(strtolower(trim($value))) : null;
        if ($case === null) {
            // Echo only a short, single-line piece of what was sent: it ends up in the SPA.
            $shown = is_string($value) ? ' "' . mb_substr($this->line($value), 0, self::ECHO_MAX) . '"' : '';
            $warnings[] = "Ignored an unrecognised {$field}{$shown}.";
        }

        return $case;
    }
}
