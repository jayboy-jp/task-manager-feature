<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\DueFilter;
use App\Domain\SortDirection;
use App\Domain\TaskSortField;

/**
 * Turns a TaskFilter / TaskSort into SQL text plus bound parameters, shared by TaskRepository::search() and
 * ::statusCounts() so the list and the tab badges can never disagree.
 *
 * Rules that keep the documented indexes usable (docs/queries.sql):
 *  - only predicates that are present are emitted, never `(:x IS NULL OR col = :x)`;
 *  - identifiers come from fixed maps keyed by enum, request text never reaches the SQL string;
 *  - every placeholder name is used once (native prepared statements do not allow reuse).
 *
 * The table is aliased `t` everywhere.
 */
final class TaskQueryBuilder
{
    /**
     * @return array{0: string, 1: array<string, int|string>} WHERE fragment (empty string when unrestricted) and parameters
     */
    public function where(TaskFilter $filter): array
    {
        $predicates = [];
        $params = [];

        if ($filter->ownerId !== null) {
            $predicates[] = 't.user_id = :owner_id';
            $params['owner_id'] = $filter->ownerId;
        }

        if ($filter->statuses !== []) {
            $predicates[] = 't.status IN (' . $this->placeholders('status', $filter->statuses, $params) . ')';
        }

        if ($filter->priorities !== []) {
            $predicates[] = 't.priority IN (' . $this->placeholders('priority', $filter->priorities, $params) . ')';
        }

        if ($filter->categories !== [] && $filter->includeUncategorised) {
            $predicates[] = '(t.category IN (' . $this->placeholders('category', $filter->categories, $params)
                . ') OR t.category IS NULL)';
        } elseif ($filter->categories !== []) {
            $predicates[] = 't.category IN (' . $this->placeholders('category', $filter->categories, $params) . ')';
        } elseif ($filter->includeUncategorised) {
            $predicates[] = 't.category IS NULL';
        }

        if ($filter->search !== null && $filter->search !== '') {
            $pattern = Like::contains($filter->search);
            $predicates[] = "(t.title LIKE :q_title ESCAPE '!' OR t.description LIKE :q_description ESCAPE '!')";
            $params['q_title'] = $pattern;
            $params['q_description'] = $pattern;
        }

        if ($filter->due !== null) {
            $predicates[] = match ($filter->due) {
                DueFilter::Overdue => "t.status <> 'done' AND t.due_date < :due_today",
                DueFilter::Today => "t.status <> 'done' AND t.due_date = :due_today",
                DueFilter::Week => "t.status <> 'done' AND t.due_date BETWEEN :due_today AND :due_week_end",
                DueFilter::None => 't.due_date IS NULL',
            };
            if ($filter->due !== DueFilter::None) {
                $params['due_today'] = $filter->today;
            }
            if ($filter->due === DueFilter::Week) {
                $params['due_week_end'] = $filter->weekEnd;
            }
        }

        return [$predicates === [] ? '' : 'WHERE ' . implode(' AND ', $predicates), $params];
    }

    /**
     * The ORDER BY clause. `id` is always the final tie-break, in the same direction, so pages never overlap or
     * skip rows when the sort column has duplicates.
     */
    public function orderBy(TaskSort $sort): string
    {
        $dir = $sort->direction === SortDirection::Asc ? 'ASC' : 'DESC';

        $columns = match ($sort->field) {
            TaskSortField::CreatedAt => "t.created_at $dir",
            TaskSortField::UpdatedAt => "t.updated_at $dir",
            // Tasks without a due date sort last in both directions ("IS NULL" is 0 for dated rows).
            TaskSortField::DueDate => "t.due_date IS NULL, t.due_date $dir",
            // ENUM columns sort by their declared position, i.e. business order (low < urgent, todo < done).
            TaskSortField::Priority => "t.priority $dir",
            TaskSortField::Title => "t.title $dir",
            TaskSortField::Status => "t.status $dir",
        };

        return "ORDER BY $columns, t.id $dir";
    }

    /**
     * @param list<\BackedEnum>         $values
     * @param array<string, int|string> $params bound parameters, extended in place
     */
    private function placeholders(string $prefix, array $values, array &$params): string
    {
        $names = [];
        foreach ($values as $i => $value) {
            $name = $prefix . '_' . $i;
            $params[$name] = (string) $value->value;
            $names[] = ':' . $name;
        }

        return implode(', ', $names);
    }
}
