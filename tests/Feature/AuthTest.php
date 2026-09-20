<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function createUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'username' => 'testuser',
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'first_name' => 'Test',
            'last_name' => 'User',
            'role' => 'student',
            'is_active' => true,
        ], $overrides));
    }

    public function test_register_success(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'username' => 'newuser',
            'email' => 'new@example.com',
            'password' => 'password123',
            'firstName' => 'Ali',
            'lastName' => 'Rezaei',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['id', 'username', 'email', 'firstName', 'lastName', 'role'],
            ])
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
    }

    public function test_register_duplicate_email_fails(): void
    {
        $this->createUser(['email' => 'dup@example.com']);

        $response = $this->postJson('/api/auth/register', [
            'username' => 'another',
            'email' => 'dup@example.com',
            'password' => 'password123',
            'firstName' => 'Another',
            'lastName' => 'User',
        ]);

        $response->assertStatus(409)
            ->assertJson(['success' => false]);
    }

    public function test_register_validation_error(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'username' => 'ab',
            'email' => 'not-an-email',
            'password' => '123',
        ]);

        $response->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_login_success(): void
    {
        $this->createUser(['email' => 'login@example.com']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'login@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => ['user', 'accessToken', 'refreshToken'],
            ]);
    }

    public function test_login_wrong_password_fails(): void
    {
        $this->createUser(['email' => 'wrong@example.com']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'wrong@example.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_login_nonexistent_user_fails(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_me_with_valid_token(): void
    {
        $user = $this->createUser(['email' => 'me@example.com']);
        $token = \App\Support\JwtService::sign(['sub' => $user->id, 'role' => $user->role], '15m');

        $response = $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/auth/me');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => ['email' => 'me@example.com'],
            ]);
    }

    public function test_me_without_token_fails(): void
    {
        $response = $this->getJson('/api/auth/me');

        $response->assertStatus(401);
    }

    public function test_refresh_token_success(): void
    {
        $user = $this->createUser(['email' => 'refresh@example.com']);
        $refreshToken = \App\Support\JwtService::sign(['sub' => $user->id, 'type' => 'refresh'], '7d');

        $response = $this->postJson('/api/auth/refresh-token', [
            'refreshToken' => $refreshToken,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => ['accessToken'],
            ]);
    }

    public function test_refresh_token_with_access_token_fails(): void
    {
        $user = $this->createUser(['email' => 'badrefresh@example.com']);
        $accessToken = \App\Support\JwtService::sign(['sub' => $user->id, 'role' => $user->role], '15m');

        $response = $this->postJson('/api/auth/refresh-token', [
            'refreshToken' => $accessToken,
        ]);

        $response->assertStatus(401);
    }

    public function test_health_endpoint(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonStructure(['success', 'message', 'time']);
    }
}
