<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\DueFilter;
use App\Domain\SortDirection;
use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskSortField;
use App\Domain\TaskStatus;
use App\Http\Pagination;
use App\Repository\TaskSort;
use App\Validation\Validator;

/** Reads the filters, sort and pagination of GET /tasks and rejects anything outside the documented values. */
final class TaskQueryParser
{
    /**
     * @param array<array-key, mixed> $query
     *
     * @throws \App\Exception\BadRequestException 400 invalid_query with one message list per bad parameter
     */
    public function parse(array $query): TaskListQuery
    {
        $v = Validator::forQuery($query);

        $statuses = $this->enums($v->enumList('status', TaskStatus::class));
        $priorities = $this->enums($v->enumList('priority', TaskPriority::class));
        $categoryItems = $v->enumList('category', TaskCategory::class, ['none']);
        $categories = $this->enums($categoryItems);
        $scope = TaskScopeQuery::read($v);

        $parsed = new TaskListQuery(
            pagination: Pagination::fromQuery($v),
            sort: new TaskSort(
                $v->enum('sort', TaskSortField::class) ?? TaskSortField::CreatedAt,
                $v->enum('order', SortDirection::class) ?? SortDirection::Desc,
            ),
            scope: $scope->scope,
            ownerId: $scope->ownerId,
            statuses: $statuses,
            priorities: $priorities,
            categories: $categories,
            includeUncategorised: in_array('none', $categoryItems, true),
            search: $v->string('q', 1, 100, required: false, nullable: true),
            due: $v->enum('due', DueFilter::class),
        );
        $v->throwIfInvalid();

        return $parsed;
    }

    /**
     * Keeps only the enum cases of a list that may also carry raw extras such as "none".
     *
     * @template T of \BackedEnum
     * @param list<T|string> $items
     * @return list<T>
     */
    private function enums(array $items): array
    {
        return array_values(array_filter($items, static fn (mixed $item): bool => $item instanceof \BackedEnum));
    }
}
