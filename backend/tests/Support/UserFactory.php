<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Role;
use App\Domain\User;
use App\Repository\UserRepository;
use App\Security\PasswordHasher;
use DateTimeImmutable;

/** Creates accounts directly in the database. Hashing uses the cheap cost of phpunit.xml.dist, so it is fast. */
final class UserFactory
{
    public const PASSWORD = 'Password123';

    private int $sequence = 0;

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
    ) {
    }

    public function create(
        ?string $email = null,
        Role $role = Role::User,
        string $name = 'Test User',
        string $password = self::PASSWORD,
        bool $active = true,
        ?DateTimeImmutable $tokensValidAfter = null,
    ): User {
        ++$this->sequence;
        $user = $this->users->create($name, $email ?? sprintf('user%d@example.test', $this->sequence), $this->hasher->hash($password), $role);

        if (!$active) {
            $this->users->updateAdminFields($user->id, ['is_active' => 0]);
        }
        if ($tokensValidAfter !== null) {
            $this->users->setTokensValidAfter($user->id, $tokensValidAfter);
        }

        return $this->users->find($user->id) ?? throw new \LogicException('The user just created cannot be read back.');
    }

    public function admin(?string $email = null): User
    {
        return $this->create($email, Role::Admin, 'Test Admin');
    }
}
