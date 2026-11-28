<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\Support\AuthTestCase;

final class ProfileTest extends AuthTestCase
{
    public function testMeReturnsTheCurrentUser(): void
    {
        $user = $this->users()->create('jane@example.com', name: 'Jane');
        $session = $this->signIn($user);

        $response = $this->request('GET', '/api/auth/me', $this->bearer($session['access']));

        self::assertSame(200, $response->getStatusCode());
        $data = $this->data($response);
        self::assertSame(
            [
                'id' => $user->id,
                'name' => 'Jane',
                'email' => 'jane@example.com',
                'role' => 'user',
                'is_active' => true,
                'created_at' => $data['created_at'],
                'last_login_at' => '2026-11-27T10:00:00Z',
            ],
            $data,
        );
        self::assertStringNotContainsString('password', (string) $response->getBody());
        self::assertStringNotContainsString('tokens_valid_after', (string) $response->getBody());
    }

    public function testMeNeedsAnAccessToken(): void
    {
        $this->assertError($this->request('GET', '/api/auth/me'), 401, 'token_missing');
    }

    public function testUpdateMeChangesOnlyTheName(): void
    {
        $user = $this->users()->create('jane@example.com', name: 'Jane');
        $session = $this->signIn($user);

        $response = $this->send('PATCH', '/api/auth/me', $this->bearer($session['access']), [
            'name' => '  Jane Q. Doe ',
            'email' => 'other@example.com',
            'role' => 'admin',
            'is_active' => false,
        ]);

        self::assertSame(200, $response->getStatusCode());
        $data = $this->data($response);
        self::assertSame('Jane Q. Doe', $data['name']);
        self::assertSame('jane@example.com', $data['email']);
        self::assertSame('user', $data['role']);
        self::assertTrue($data['is_active']);
        self::assertSame('Jane Q. Doe', $this->scalar("SELECT name FROM users WHERE id = {$user->id}"));
        self::assertSame('jane@example.com', $this->scalar("SELECT email FROM users WHERE id = {$user->id}"));
    }

    public function testUpdateMeValidatesTheName(): void
    {
        $session = $this->signIn($this->users()->create());
        $headers = $this->bearer($session['access']);

        $this->assertError($this->send('PATCH', '/api/auth/me', $headers, []), 422, 'validation_failed', ['name']);
        $this->assertError($this->send('PATCH', '/api/auth/me', $headers, ['name' => '   ']), 422, 'validation_failed', ['name']);
        $this->assertError($this->send('PATCH', '/api/auth/me', $headers, ['name' => str_repeat('n', 101)]), 422, 'validation_failed', ['name']);
        $this->assertError($this->send('PATCH', '/api/auth/me', $headers, ['name' => 7]), 422, 'validation_failed', ['name']);
    }

    public function testUpdateMeNeedsAnAccessToken(): void
    {
        $this->assertError($this->send('PATCH', '/api/auth/me', [], ['name' => 'X']), 401, 'token_missing');
    }
}
