<?php

declare(strict_types=1);

namespace App\Ai;

use App\Domain\TaskCategory;
use App\Domain\TaskPriority;

/** A normalised priority/category suggestion with a one-sentence rationale. */
final readonly class Suggestion
{
    /** @param list<string> $warnings */
    public function __construct(
        public TaskPriority $priority,
        public ?TaskCategory $category,
        public string $rationale,
        public string $source,
        public ?string $model,
        public array $warnings = [],
    ) {
    }

    public function withWarning(string $warning): self
    {
        return new self($this->priority, $this->category, $this->rationale, $this->source, $this->model, [...$this->warnings, $warning]);
    }
}
