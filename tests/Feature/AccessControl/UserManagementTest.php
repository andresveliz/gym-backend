<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_super_admin_can_list_users(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('res', true);
    }

    public function test_user_without_permission_cannot_list_users(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_inactive_user_cannot_list_users(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_INACTIVE]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/users')->assertStatus(403);
    }

    public function test_admin_can_create_user_with_roles(): void
    {
        $this->actingAsRole('admin-general');

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Nuevo Usuario',
            'email' => 'nuevo@example.com',
            'password' => 'password123',
            'roles' => ['recepcionista'],
        ]);

        $response->assertCreated()->assertJsonPath('res', true);

        $created = User::where('email', 'nuevo@example.com')->first();
        $this->assertNotNull($created);
        $this->assertTrue($created->hasRole('recepcionista'));
        $this->assertSame(User::STATUS_ACTIVE, $created->status);
    }

    public function test_user_without_permission_cannot_create_users(): void
    {
        $this->actingAsRole('recepcionista');

        $this->postJson('/api/v1/users', [
            'name' => 'Otro',
            'email' => 'otro@example.com',
            'password' => 'password123',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'otro@example.com']);
    }

    public function test_non_super_admin_cannot_assign_super_admin_role(): void
    {
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/users', [
            'name' => 'Elevado',
            'email' => 'elevado@example.com',
            'password' => 'password123',
            'roles' => ['super-admin'],
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'elevado@example.com']);
    }

    public function test_super_admin_can_assign_super_admin_role(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/users', [
            'name' => 'Otro Super',
            'email' => 'super2@example.com',
            'password' => 'password123',
            'roles' => ['super-admin'],
        ])->assertCreated();

        $created = User::where('email', 'super2@example.com')->first();
        $this->assertTrue($created->isSuperAdmin());
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'duplicado@example.com']);
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/users', [
            'name' => 'Duplicado',
            'email' => 'duplicado@example.com',
            'password' => 'password123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_unauthenticated_user_cannot_list_users(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }
}
