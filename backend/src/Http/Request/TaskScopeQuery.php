<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Validation\Validator;

/**
 * The `scope` / `owner_id` pair shared by GET /tasks and GET /tasks/stats.
 *
 * `scope=mine` together with `owner_id` is contradictory (owner_id implies scope=all), so it is a 400 rather than
 * a silent preference for one of them.
 */
final readonly class TaskScopeQuery
{
    public const array SCOPES = ['mine', 'all'];

    public function __construct(
        public ?string $scope,
        public ?int $ownerId,
    ) {
    }

    /** Reads and validates the two parameters, recording problems on `$v` (the caller throws). */
    public static function read(Validator $v): self
    {
        $scope = $v->string('scope', 1, 10, required: false, nullable: true);
        if ($scope !== null && !in_array($scope, self::SCOPES, true)) {
            $v->fail('scope', 'Must be one of: ' . implode(', ', self::SCOPES) . '.');
            $scope = null;
        }
        $ownerId = $v->int('owner_id', 1);
        if ($scope === 'mine' && $ownerId !== null) {
            $v->fail('owner_id', 'Cannot be combined with scope=mine.');
        }

        return new self($scope, $ownerId);
    }
}
