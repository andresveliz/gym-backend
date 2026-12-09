<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_login_returns_bearer_token(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonStructure([
                'res',
                'message',
                'data' => ['token', 'token_type', 'user' => ['id', 'email']],
            ]);
    }

    public function test_login_rejects_wrong_password(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(401)->assertJsonPath('res', false);
    }

    public function test_login_rejects_inactive_user(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
            'status' => User::STATUS_INACTIVE,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->assertStatus(403)->assertJsonPath('res', false);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_inactive_user_is_blocked_by_middleware(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_INACTIVE,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('res', false)
            ->assertJsonPath('message', 'Usuario inactivo.');
    }

    public function test_inactive_user_cannot_access_protected_endpoints(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_INACTIVE,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/users')->assertStatus(403);
        $this->getJson('/api/v1/roles')->assertStatus(403);
        $this->getJson('/api/v1/branches')->assertStatus(403);
    }

    public function test_previously_issued_token_is_blocked_after_deactivation(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('audit')->plainTextToken;

        // Token works while the user is active.
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        // The very same token must stop working once deactivated.
        $user->update(['status' => User::STATUS_INACTIVE]);

        // Production rebuilds the auth guard on every request; Feature tests
        // share the application instance, so drop the cached guard/user.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('res', false);
    }

    public function test_inactive_user_cannot_execute_authenticated_write_operations(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_INACTIVE,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/users', [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'password' => 'password123',
        ])->assertStatus(403);

        $this->postJson('/api/v1/roles', [
            'name' => 'blocked-role',
        ])->assertStatus(403);

        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
        $this->assertDatabaseMissing('roles', ['name' => 'blocked-role']);
    }
}
