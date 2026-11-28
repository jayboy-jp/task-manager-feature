<?php

declare(strict_types=1);

namespace App\Ai;

use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;

/** A normalised, trustworthy task suggestion (see SuggestionNormalizer) plus where it came from. */
final readonly class ParsedTask
{
    /** @param list<string> $warnings */
    public function __construct(
        public string $title,
        public ?string $description,
        public TaskPriority $priority,
        public ?TaskCategory $category,
        public ?string $dueDate,
        public TaskStatus $status,
        public string $source,
        public ?string $model,
        public array $warnings = [],
    ) {
    }

    public function withWarning(string $warning): self
    {
        return new self(
            $this->title,
            $this->description,
            $this->priority,
            $this->category,
            $this->dueDate,
            $this->status,
            $this->source,
            $this->model,
            [...$this->warnings, $warning],
        );
    }

    /** @return array<string, mixed> the `suggestion` object of the API response */
    public function suggestion(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority->value,
            'category' => $this->category?->value,
            'due_date' => $this->dueDate,
            'status' => $this->status->value,
        ];
    }
}
