<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Role;
use App\Domain\SortDirection;
use App\Domain\User;
use App\Exception\EmailTakenException;
use App\Http\Pagination;
use App\Support\Time;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;

/**
 * All SQL on `users`. Reads join `roles` so a User always carries its CURRENT role
 * (the auth middleware relies on that: demotion is effective on the next request).
 * Query shapes follow docs/queries.sql (A1, A2, A3 and Q3 step 1).
 */
final class UserRepository
{
    private const SELECT = 'SELECT u.id, u.name, u.email, u.password_hash, u.is_active, u.tokens_valid_after,
        u.last_login_at, u.created_at, u.updated_at, r.name AS role
        FROM users AS u
        JOIN roles AS r ON r.id = u.role_id';

    /** MySQL error number for a duplicate entry on a unique key (the only unique key besides the PK is the e-mail). */
    private const DUPLICATE_KEY = 1062;

    /** Admin-list `sort` values mapped to fixed SQL: request text never reaches the query. */
    private const SORT_COLUMNS = [
        'created_at' => 'u.created_at',
        'name' => 'u.name',
        'email' => 'u.email',
        // NULL sorts as the smallest value in MySQL, i.e. "never signed in" is the oldest login.
        'last_login_at' => 'u.last_login_at',
        'role' => 'r.name',
    ];

    /** Columns an admin may change (allow-list). */
    private const ADMIN_FIELDS = ['role_id', 'is_active', 'name'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $id): ?User
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE u.id = :id');
        $statement->execute(['id' => $id]);

        return $this->hydrateOne($statement);
    }

    public function findByEmail(string $email): ?User
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE u.email = :email');
        $statement->execute(['email' => $email]);

        return $this->hydrateOne($statement);
    }

    /**
     * The caller passes an already trimmed, lower-cased e-mail. The unique key is the real
     * guard against duplicates (race-safe), so a violation is translated rather than pre-checked.
     *
     * @throws EmailTakenException
     */
    public function create(string $name, string $email, string $passwordHash, Role $role): User
    {
        try {
            $this->pdo->prepare(
                'INSERT INTO users (role_id, name, email, password_hash)
                 VALUES (:role_id, :name, :email, :password_hash)'
            )->execute([
                'role_id' => $role->id(),
                'name' => $name,
                'email' => $email,
                'password_hash' => $passwordHash,
            ]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === self::DUPLICATE_KEY) {
                throw new EmailTakenException('E-mail address is already registered.', 0, $e);
            }
            throw $e;
        }

        $user = $this->find((int) $this->pdo->lastInsertId());
        if ($user === null) {
            throw new \LogicException('A user that was just inserted could not be read back.');
        }

        return $user;
    }

    public function markLogin(int $id, DateTimeImmutable $at): void
    {
        $this->updateColumn($id, 'last_login_at', Time::toDb($at));
    }

    public function updateName(int $id, string $name): void
    {
        $this->updateColumn($id, 'name', $name);
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->updateColumn($id, 'password_hash', $passwordHash);
    }

    /** Access tokens issued before `$at` stop working (logout-all, password change or reset, deactivation). */
    public function setTokensValidAfter(int $id, DateTimeImmutable $at): void
    {
        $this->updateColumn($id, 'tokens_valid_after', Time::toDb($at));
    }

    /**
     * @param array<string, mixed> $changes allow-list: role_id, is_active, name
     *
     * @throws InvalidArgumentException for any other key
     */
    public function updateAdminFields(int $id, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $assignments = [];
        $params = ['id' => $id];
        foreach ($changes as $field => $value) {
            if (!in_array($field, self::ADMIN_FIELDS, true)) {
                throw new InvalidArgumentException(sprintf('Field "%s" cannot be updated by an administrator.', $field));
            }
            $assignments[] = sprintf('%s = :%s', $field, $field);
            $params[$field] = is_bool($value) ? (int) $value : $value;
        }

        $this->pdo->prepare('UPDATE users SET ' . implode(', ', $assignments) . ' WHERE id = :id')->execute($params);
    }

    /** @return list<User> */
    public function search(UserSearch $search, Pagination $pagination): array
    {
        [$where, $params] = $this->searchPredicates($search);

        $direction = $search->direction === SortDirection::Asc ? 'ASC' : 'DESC';
        $sql = self::SELECT . $where
            . sprintf(' ORDER BY %s %s, u.id %s', self::SORT_COLUMNS[$search->sort->value], $direction, $direction)
            . ' LIMIT :limit OFFSET :offset';

        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue('limit', $pagination->perPage, PDO::PARAM_INT);
        $statement->bindValue('offset', $pagination->offset(), PDO::PARAM_INT);
        $statement->execute();

        $users = [];
        while (($row = $statement->fetch()) !== false) {
            $users[] = $this->hydrate($row);
        }

        return $users;
    }

    public function countSearch(UserSearch $search): int
    {
        [$where, $params] = $this->searchPredicates($search);

        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM users AS u' . $where);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * Ids of the active administrators, read with a row lock (query A3). AdminUserService calls it
     * inside the transaction that demotes or deactivates someone: the lock serialises two admins
     * removing each other, so the "last admin" rule cannot be raced.
     *
     * @return list<int>
     */
    public function lockActiveAdmins(): array
    {
        $statement = $this->pdo->prepare('SELECT id FROM users WHERE role_id = :role_id AND is_active = 1 FOR UPDATE');
        $statement->execute(['role_id' => Role::Admin->id()]);

        return array_values(array_map(static fn (mixed $id): int => (int) $id, $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Compact user list for dropdowns, ordered by name.
     *
     * @return list<array{id: int, name: string, email: string, is_active: bool}>
     */
    public function options(?string $q, int $limit): array
    {
        [$where, $params] = $this->optionPredicates($q);

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.name, u.email, u.is_active FROM users AS u' . $where
            . ' ORDER BY u.name ASC, u.id ASC LIMIT :limit'
        );
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $options = [];
        while (($row = $statement->fetch()) !== false) {
            $options[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'is_active' => (bool) $row['is_active'],
            ];
        }

        return $options;
    }

    public function countOptions(?string $q): int
    {
        [$where, $params] = $this->optionPredicates($q);

        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM users AS u' . $where);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * Only predicates that are present are added (never "(:x IS NULL OR ...)", which defeats indexes).
     *
     * @return array{0: string, 1: array<string, int|string>}
     */
    private function searchPredicates(UserSearch $search): array
    {
        $predicates = [];
        $params = [];

        if ($search->role !== null) {
            $predicates[] = 'u.role_id = :role_id';
            $params['role_id'] = $search->role->id();
        }
        if ($search->isActive !== null) {
            $predicates[] = 'u.is_active = :is_active';
            $params['is_active'] = (int) $search->isActive;
        }
        if ($search->q !== null && $search->q !== '') {
            $predicates[] = "(u.name LIKE :q_name ESCAPE '!' OR u.email LIKE :q_email ESCAPE '!')";
            $params['q_name'] = $params['q_email'] = Like::contains($search->q);
        }

        return [$predicates === [] ? '' : ' WHERE ' . implode(' AND ', $predicates), $params];
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function optionPredicates(?string $q): array
    {
        if ($q === null || $q === '') {
            return ['', []];
        }

        $pattern = Like::contains($q);

        return [" WHERE (u.name LIKE :q_name ESCAPE '!' OR u.email LIKE :q_email ESCAPE '!')", ['q_name' => $pattern, 'q_email' => $pattern]];
    }

    /** @param non-empty-string $column a fixed column name chosen by the calling method, never user input */
    private function updateColumn(int $id, string $column, string $value): void
    {
        $this->pdo->prepare(sprintf('UPDATE users SET %s = :value WHERE id = :id', $column))
            ->execute(['value' => $value, 'id' => $id]);
    }

    private function hydrateOne(PDOStatement $statement): ?User
    {
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): User
    {
        return new User(
            id: (int) $row['id'],
            name: (string) $row['name'],
            email: (string) $row['email'],
            passwordHash: (string) $row['password_hash'],
            role: Role::from((string) $row['role']),
            isActive: (bool) $row['is_active'],
            tokensValidAfter: Time::fromDb($row['tokens_valid_after']),
            lastLoginAt: Time::fromDb($row['last_login_at']),
            createdAt: Time::fromDb($row['created_at']) ?? throw new \LogicException('users.created_at is NOT NULL.'),
            updatedAt: Time::fromDb($row['updated_at']) ?? throw new \LogicException('users.updated_at is NOT NULL.'),
        );
    }
}
