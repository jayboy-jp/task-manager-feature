<?php

declare(strict_types=1);

namespace App\Domain;

/** Sortable columns of the admin user list (the `sort` query parameter). */
enum UserSortField: string
{
    case CreatedAt = 'created_at';
    case Name = 'name';
    case Email = 'email';
    case LastLoginAt = 'last_login_at';
    case Role = 'role';
}
