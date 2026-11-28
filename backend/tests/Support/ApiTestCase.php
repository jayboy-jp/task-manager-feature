<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Role;
use App\Domain\User;
use Psr\Http\Message\ResponseInterface;

/**
 * Helpers for tests that call authenticated endpoints: create accounts, mint access tokens with the harness
 * TokenFactory (never through the login endpoint, so these tests do not depend on the auth module) and insert
 * tasks with exact timestamps.
 */
abstract class ApiTestCase extends IntegrationTestCase
{
    private int $taskSequence = 0;

    protected function users(): UserFactory
    {
        return $this->container->get(UserFactory::class);
    }

    protected function user(string $name = 'Test User'): User
    {
        return $this->users()->create(name: $name);
    }

    protected function admin(string $name = 'Test Admin'): User
    {
        return $this->users()->create(role: Role::Admin, name: $name);
    }

    protected function tokenFor(User $user): string
    {
        return $this->container->get(TokenFactory::class)->valid($user);
    }

    /**
     * An authenticated call. `$user` null sends no Authorization header.
     *
     * @param array<string, string> $headers
     * @param array<array-key, mixed>|string|null $body
     */
    protected function api(string $method, string $uri, ?User $user = null, array|string|null $body = null, array $headers = []): ResponseInterface
    {
        if ($user !== null) {
            $headers += $this->bearer($this->tokenFor($user));
        }

        if ($body === []) {
            // An empty PHP array would be encoded as a JSON list; the API wants an object.
            $body = '{}';
            $headers += ['Content-Type' => 'application/json'];
        }

        return $this->request($method, $uri, $headers, $body);
    }

    /**
     * Inserts a task row directly (no service, no audit) so tests control every column.
     *
     * @param array<string, scalar|null> $values column => value, merged over sensible defaults
     */
    protected function insertTask(User $owner, array $values = []): int
    {
        ++$this->taskSequence;
        $row = $values + [
            'user_id' => $owner->id,
            'title' => 'Task ' . $this->taskSequence,
            'status' => 'todo',
            'priority' => 'medium',
            'created_at' => '2026-11-20 09:00:00',
            'updated_at' => $values['created_at'] ?? '2026-11-20 09:00:00',
        ];
        if (($row['status'] ?? null) === 'done' && !array_key_exists('completed_at', $row)) {
            $row['completed_at'] = '2026-11-25 12:00:00';
        }

        $columns = array_keys($row);
        $statement = $this->pdo->prepare(
            'INSERT INTO tasks (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')',
        );
        $statement->execute($row);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed> */
    protected function data(ResponseInterface $response): array
    {
        $body = $this->json($response);
        self::assertArrayHasKey('data', $body, (string) $response->getBody());
        self::assertIsArray($body['data']);

        /** @var array<string, mixed> $data */
        $data = $body['data'];

        return $data;
    }

    /**
     * The ids of a list response, in order.
     *
     * @return list<int>
     */
    protected function ids(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->json($response);
        self::assertIsArray($body['data']);

        return array_values(array_map(static fn (array $item): int => $item['id'], $body['data']));
    }
}
