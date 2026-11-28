<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Builds LIKE patterns from user text.
 *
 * The escape character is '!' (not the default backslash) and the SQL always says ESCAPE '!', so the result does
 * not depend on the NO_BACKSLASH_ESCAPES SQL mode and a search for "100%" matches the literal text.
 */
final class Like
{
    /** Pattern that matches `$term` anywhere in a column; `!`, `%` and `_` in the term match literally. */
    public static function contains(string $term): string
    {
        return '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
