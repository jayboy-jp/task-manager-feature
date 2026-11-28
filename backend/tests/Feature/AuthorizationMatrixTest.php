<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

/**
 * Every route x {anonymous, owner, other user, administrator} with the exact status each must answer.
 *
 * To cover a new route add ONE row to routes(): method, path (`{task}` is a task owned by the "user" subject,
 * `{user}` a third account), an optional body and the four expected statuses in the order anonymous, user,
 * other, admin. The "user" subject owns the task, "other" is a second regular user, "admin" is an administrator.
 */
final class AuthorizationMatrixTest extends ApiTestCase
{
    private const SUBJECTS = ['anonymous', 'user', 'other', 'admin'];

    /**
     * @return list<array{string, string, array<string, mixed>|null, array{int, int, int, int}}>
     */
    private static function routes(): array
    {
        $task = ['title' => 'Edited', 'status' => 'todo', 'priority' => 'low'];

        return [
            // system: public
            ['GET', '/api/health', null, [200, 200, 200, 200]],
            // tasks: any authenticated user, ownership decides the rest
            ['GET', '/api/tasks', null, [401, 200, 200, 200]],
            ['POST', '/api/tasks', ['title' => 'New'], [401, 201, 201, 201]],
            ['GET', '/api/tasks/stats', null, [401, 200, 200, 200]],
            ['GET', '/api/tasks/{task}', null, [401, 200, 403, 200]],
            ['PUT', '/api/tasks/{task}', $task, [401, 200, 403, 200]],
            ['PATCH', '/api/tasks/{task}', ['title' => 'Edited'], [401, 200, 403, 200]],
            ['DELETE', '/api/tasks/{task}', null, [401, 204, 403, 204]],
            // task listing options reserved for administrators
            ['GET', '/api/tasks?scope=all', null, [401, 403, 403, 200]],
            ['GET', '/api/tasks/stats?scope=all', null, [401, 403, 403, 200]],
            ['POST', '/api/tasks', ['title' => 'For someone', 'user_id' => 1], [401, 403, 403, 201]],
            // admin: administrators only
            ['GET', '/api/admin/users', null, [401, 403, 403, 200]],
            ['GET', '/api/admin/users/options', null, [401, 403, 403, 200]],
            ['GET', '/api/admin/users/{user}', null, [401, 403, 403, 200]],
            ['PATCH', '/api/admin/users/{user}', ['name' => 'Renamed'], [401, 403, 403, 200]],
            ['GET', '/api/admin/audit-logs', null, [401, 403, 403, 200]],
        ];
    }

    /** @return iterable<string, array{string, string, array<string, mixed>|null, string, int}> */
    public static function matrix(): iterable
    {
        foreach (self::routes() as $row => [$method, $path, $body, $expected]) {
            foreach (self::SUBJECTS as $i => $subject) {
                yield sprintf('#%02d %s %s as %s', $row + 1, $method, $path, $subject) => [$method, $path, $body, $subject, $expected[$i]];
            }
        }
    }

    /** @param array<string, mixed>|null $body */
    #[DataProvider('matrix')]
    public function testStatus(string $method, string $path, ?array $body, string $subject, int $expected): void
    {
        $owner = $this->user('Owner');
        $other = $this->user('Other');
        $admin = $this->admin();
        $target = $this->user('Target');
        $task = $this->insertTask($owner);

        $actor = match ($subject) {
            'user' => $owner,
            'other' => $other,
            'admin' => $admin,
            default => null,
        };
        $uri = strtr($path, ['{task}' => (string) $task, '{user}' => (string) $target->id]);
        if ($body !== null && ($body['user_id'] ?? null) === 1) {
            $body['user_id'] = $target->id;
        }

        $response = $this->api($method, $uri, $actor, $body);

        self::assertSame($expected, $response->getStatusCode(), $this->describe($actor, (string) $response->getBody()));
        if ($expected === 401) {
            $this->assertError($response, 401, 'token_missing');
        } elseif ($expected === 403) {
            $this->assertError($response, 403, 'forbidden');
        }
    }

    private function describe(?User $actor, string $body): string
    {
        return ($actor === null ? 'anonymous' : "user {$actor->id} ({$actor->role->value})") . ': ' . $body;
    }

    public function testAForgedOrExpiredTokenIsRejectedOnEveryProtectedArea(): void
    {
        $user = $this->user();
        $tokens = $this->container->get(\Tests\Support\TokenFactory::class);

        foreach (['/api/tasks', '/api/tasks/stats', '/api/admin/users'] as $uri) {
            $this->assertError($this->request('GET', $uri, $this->bearer($tokens->forged($user))), 401, 'token_invalid');
            $this->assertError($this->request('GET', $uri, $this->bearer($tokens->expired($user))), 401, 'token_expired');
            $this->assertError($this->request('GET', $uri, $this->bearer($tokens->algNone($user))), 401, 'token_invalid');
        }
    }
}
