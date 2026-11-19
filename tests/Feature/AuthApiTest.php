<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_user_can_register_and_receives_user_role_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'Budi@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'device_name' => 'Android test',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.email', 'budi@example.com')
            ->assertJsonPath('data.user.roles.0', 'user')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertDatabaseHas('users', ['email' => 'budi@example.com']);
    }

    public function test_registration_cannot_assign_admin_role_from_client_input(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'user@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => 'admin',
        ]);

        $response->assertCreated()->assertJsonMissing(['admin']);
        $this->assertDatabaseHas('user_roles', [
            'user_id' => $response->json('data.user.id'),
            'role_id' => \App\Models\Role::query()->where('role_code', 'user')->value('id'),
        ]);
    }

    public function test_email_is_unique_case_insensitively(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'One', 'email' => 'same@example.com',
            'password' => 'StrongPass123!', 'password_confirmation' => 'StrongPass123!',
        ])->assertCreated();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Two', 'email' => 'SAME@example.com',
            'password' => 'StrongPass123!', 'password_confirmation' => 'StrongPass123!',
        ])->assertUnprocessable();
    }

    public function test_login_me_and_logout_flow(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Login User', 'email' => 'login@example.com',
            'password' => 'StrongPass123!', 'password_confirmation' => 'StrongPass123!',
        ])->assertCreated();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'LOGIN@example.com', 'password' => 'StrongPass123!',
            'device_name' => 'Test device',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.email', 'login@example.com');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    }
}
