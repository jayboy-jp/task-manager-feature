<?php

declare(strict_types=1);

namespace App\Domain;

/** Sort direction (the dir query parameter). */
enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
