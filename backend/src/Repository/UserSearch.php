<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Role;
use App\Domain\SortDirection;
use App\Domain\UserSortField;

/** Filters and ordering of the admin user list. A null filter means "do not filter". */
final readonly class UserSearch
{
    public function __construct(
        public ?string $q = null,
        public ?Role $role = null,
        public ?bool $isActive = null,
        public UserSortField $sort = UserSortField::CreatedAt,
        public SortDirection $direction = SortDirection::Desc,
    ) {
    }
}
