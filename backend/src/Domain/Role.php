<?php

declare(strict_types=1);

namespace App\Domain;

/** Account role. The ids are the primary keys of the seeded `roles` table. */
enum Role: string
{
    case Admin = 'admin';
    case User = 'user';

    public function id(): int
    {
        return match ($this) {
            self::Admin => 1,
            self::User => 2,
        };
    }

    public static function fromId(int $id): self
    {
        return match ($id) {
            1 => self::Admin,
            2 => self::User,
            default => throw new \ValueError(sprintf('%d is not a valid role id.', $id)),
        };
    }
}
