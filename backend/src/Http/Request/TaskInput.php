<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Validation\Validator;

/**
 * A validated task body. It exposes only the allow-listed editable fields (title, description, status, priority,
 * category, due_date, user_id): `id`, `role`, `completed_at` and anything else the client sends is never read, which
 * is the mass-assignment protection.
 *
 * Which fields count as "present" depends on the mode:
 *  - Create: the optional fields default (status todo, priority medium) and absent ones are simply not set;
 *  - Replace: absent description, category and due_date are explicitly present as null (PUT clears them);
 *  - Patch: exactly the keys the client sent.
 */
final class TaskInput
{
    /** @param array<string, mixed> $values */
    private function __construct(
        public readonly TaskInputMode $mode,
        private readonly array $values,
    ) {
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @throws \App\Exception\ValidationException 422 with one message list per invalid field
     */
    public static function fromBody(array $body, TaskInputMode $mode): self
    {
        $v = Validator::forBody($body);
        $patch = $mode === TaskInputMode::Patch;
        $values = [];

        if (!$patch || $v->has('title')) {
            $values['title'] = $v->string('title', 1, 200);
        }
        if (!$patch || $v->has('description')) {
            $values['description'] = $v->string('description', 1, 5000, required: false, nullable: true);
        }
        if (!$patch || $v->has('status')) {
            $values['status'] = $v->enum('status', TaskStatus::class, required: $mode === TaskInputMode::Replace)
                ?? ($mode === TaskInputMode::Create ? TaskStatus::Todo : null);
        }
        if (!$patch || $v->has('priority')) {
            $values['priority'] = $v->enum('priority', TaskPriority::class, required: $mode === TaskInputMode::Replace)
                ?? ($mode === TaskInputMode::Create ? TaskPriority::Medium : null);
        }
        if (!$patch || $v->has('category')) {
            $values['category'] = $v->enum('category', TaskCategory::class, nullable: true);
        }
        if (!$patch || $v->has('due_date')) {
            $values['due_date'] = $v->date('due_date');
        }
        // user_id is never defaulted here: the service decides what "omitted" means (the caller on create,
        // the current owner on replace and patch).
        if ($v->has('user_id')) {
            $values['user_id'] = $v->int('user_id', 1);
        }

        if ($patch && $body === []) {
            $v->fail('body', 'At least one field is required.');
        } elseif ($patch && $values === []) {
            $v->fail('body', 'At least one editable field is required.');
        }
        $v->throwIfInvalid();

        // Create leaves absent optional fields out; the service treats a missing key as "not provided".
        if ($mode === TaskInputMode::Create) {
            $values = array_filter($values, static fn (mixed $value, string $field): bool => $value !== null
                || $v->has($field), ARRAY_FILTER_USE_BOTH);
        }

        return new self($mode, $values);
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->values);
    }

    public function title(): ?string
    {
        $title = $this->values['title'] ?? null;

        return is_string($title) ? $title : null;
    }

    public function description(): ?string
    {
        $description = $this->values['description'] ?? null;

        return is_string($description) ? $description : null;
    }

    public function status(): ?TaskStatus
    {
        $status = $this->values['status'] ?? null;

        return $status instanceof TaskStatus ? $status : null;
    }

    public function priority(): ?TaskPriority
    {
        $priority = $this->values['priority'] ?? null;

        return $priority instanceof TaskPriority ? $priority : null;
    }

    public function category(): ?TaskCategory
    {
        $category = $this->values['category'] ?? null;

        return $category instanceof TaskCategory ? $category : null;
    }

    public function dueDate(): ?string
    {
        $dueDate = $this->values['due_date'] ?? null;

        return is_string($dueDate) ? $dueDate : null;
    }

    /**
     * The editable fields that were provided, keyed by column name. Enums stay enums, dates stay Y-m-d strings.
     * `user_id` is excluded: ownership has its own rules in the service.
     *
     * @return array<string, string|TaskStatus|TaskPriority|TaskCategory|null>
     */
    public function fields(): array
    {
        $fields = $this->values;
        unset($fields['user_id']);

        /** @var array<string, string|TaskStatus|TaskPriority|TaskCategory|null> $fields */
        return $fields;
    }

    public function userId(): ?int
    {
        $userId = $this->values['user_id'] ?? null;

        return is_int($userId) ? $userId : null;
    }
}
