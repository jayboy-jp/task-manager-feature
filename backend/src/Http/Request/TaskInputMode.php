<?php

declare(strict_types=1);

namespace App\Http\Request;

/** Which OpenAPI request schema a task body is validated against. */
enum TaskInputMode
{
    /** POST /tasks: only `title` is required, the rest has defaults. */
    case Create;
    /** PUT /tasks/{id}: `title`, `status` and `priority` are required, omitted optional fields are cleared. */
    case Replace;
    /** PATCH /tasks/{id}: only the fields present are changed, at least one is required. */
    case Patch;
}
