<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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

    public function test_admin_can_change_user_roles(): void
    {
        $target = User::factory()->create();
        $target->assignRole('recepcionista');

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => ['entrenador'],
        ])->assertOk()->assertJsonPath('res', true);

        $target->refresh();
        $this->assertTrue($target->hasRole('entrenador'));
        $this->assertFalse($target->hasRole('recepcionista'));
    }

    public function test_empty_roles_array_removes_all_roles(): void
    {
        $target = User::factory()->create();
        $target->assignRole('recepcionista');

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => [],
        ])->assertOk()->assertJsonPath('res', true);

        $this->assertSame(0, $target->fresh()->roles->count());
    }

    public function test_user_without_permission_cannot_change_roles(): void
    {
        $target = User::factory()->create();
        $target->assignRole('recepcionista');

        $this->actingAsRole('entrenador');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => ['entrenador'],
        ])->assertForbidden();

        $this->assertTrue($target->fresh()->hasRole('recepcionista'));
    }

    public function test_non_super_admin_cannot_grant_super_admin_role(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => ['super-admin'],
        ])->assertForbidden();

        $this->assertFalse($target->fresh()->hasRole('super-admin'));
    }

    public function test_non_super_admin_cannot_revoke_super_admin_role(): void
    {
        $target = User::factory()->create();
        $target->assignRole('super-admin');

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => ['recepcionista'],
        ])->assertForbidden()->assertJsonPath('res', false);

        $this->assertTrue($target->fresh()->hasRole('super-admin'));
    }

    public function test_super_admin_can_grant_super_admin_role(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => ['super-admin'],
        ])->assertOk()->assertJsonPath('res', true);

        $this->assertTrue($target->fresh()->isSuperAdmin());
    }

    public function test_changing_roles_of_missing_user_returns_404(): void
    {
        $this->actingAsRole('admin-general');

        $this->putJson('/api/v1/users/999999/roles', [
            'roles' => ['recepcionista'],
        ])->assertStatus(404)->assertJsonPath('res', false);
    }

    public function test_invalid_role_name_is_rejected_when_changing_roles(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}/roles", [
            'roles' => ['no-existe'],
        ])->assertStatus(422)->assertJsonValidationErrors(['roles.0']);
    }

    public function test_missing_roles_payload_is_rejected(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}/roles", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['roles']);
    }

    // ── Edición de usuario ─────────────────────────────────

    public function test_admin_can_edit_user(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Nombre Editado',
            'email' => 'editado@example.com',
        ])->assertOk()->assertJsonPath('res', true);

        $target->refresh();
        $this->assertSame('Nombre Editado', $target->name);
        $this->assertSame('editado@example.com', $target->email);
    }

    public function test_user_without_permission_cannot_edit_users(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('recepcionista');

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Hacker',
        ])->assertForbidden();

        $this->assertNotSame('Hacker', $target->fresh()->name);
    }

    public function test_duplicate_email_is_rejected_on_edit(): void
    {
        User::factory()->create(['email' => 'ocupado@example.com']);
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}", [
            'email' => 'ocupado@example.com',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_editing_missing_user_returns_404(): void
    {
        $this->actingAsRole('admin-general');

        $this->putJson('/api/v1/users/999999', [
            'name' => 'Nadie',
        ])->assertStatus(404)->assertJsonPath('res', false);
    }

    public function test_non_super_admin_cannot_edit_super_admin(): void
    {
        $target = User::factory()->create();
        $target->assignRole('super-admin');

        $this->actingAsRole('admin-general');

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Tocado',
        ])->assertForbidden()->assertJsonPath('res', false);

        $this->assertNotSame('Tocado', $target->fresh()->name);
    }

    public function test_super_admin_can_edit_super_admin(): void
    {
        $target = User::factory()->create();
        $target->assignRole('super-admin');

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Otro Nombre',
        ])->assertOk()->assertJsonPath('res', true);

        $this->assertSame('Otro Nombre', $target->fresh()->name);
    }

    // ── Estado de usuario ──────────────────────────────────

    public function test_admin_can_change_user_status(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->patchJson("/api/v1/users/{$target->id}/status", [
            'status' => User::STATUS_INACTIVE,
        ])->assertOk()->assertJsonPath('data.status', User::STATUS_INACTIVE);

        $this->assertSame(User::STATUS_INACTIVE, $target->fresh()->status);
    }

    public function test_invalid_status_value_is_rejected(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('admin-general');

        $this->patchJson("/api/v1/users/{$target->id}/status", [
            'status' => 'banned',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);
    }

    public function test_user_without_permission_cannot_change_status(): void
    {
        $target = User::factory()->create();

        $this->actingAsRole('recepcionista');

        $this->patchJson("/api/v1/users/{$target->id}/status", [
            'status' => User::STATUS_INACTIVE,
        ])->assertForbidden();

        $this->assertSame(User::STATUS_ACTIVE, $target->fresh()->status);
    }

    // ── Reset de password ──────────────────────────────────

    public function test_admin_can_reset_user_password(): void
    {
        $target = User::factory()->create(['password' => 'secret123']);

        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/users/{$target->id}/password/reset")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.must_change_password', true);

        $target->refresh();
        $this->assertTrue(Hash::check('12345678', $target->password));
        $this->assertTrue($target->must_change_password);
    }

    public function test_reset_revokes_existing_tokens(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin-general');
        $target = User::factory()->create(['password' => 'secret123']);
        $target->assignRole('recepcionista');

        $targetToken = $this->postJson('/api/v1/auth/login', [
            'email' => $target->email,
            'password' => 'secret123',
        ])->json('data.token');

        $this->assertNotEmpty($targetToken);

        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->json('data.token');

        $this->assertDatabaseCount('personal_access_tokens', 2);

        $this->postJson("/api/v1/users/{$target->id}/password/reset", [], [
            'Authorization' => 'Bearer '.$adminToken,
        ])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);

        // The auth guard caches the resolved user across requests within a
        // single test run; production boots a fresh app per request.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/auth/me', [
            'Authorization' => 'Bearer '.$targetToken,
        ])->assertUnauthorized();
    }

    public function test_login_after_reset_uses_default_password_and_requires_change(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin-general');
        $target = User::factory()->create(['password' => 'secret123']);

        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->json('data.token');

        $this->postJson("/api/v1/users/{$target->id}/password/reset", [], [
            'Authorization' => 'Bearer '.$adminToken,
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => $target->email,
            'password' => '12345678',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', true);
    }

    public function test_user_without_permission_cannot_reset_password(): void
    {
        $target = User::factory()->create(['password' => 'secret123']);

        $this->actingAsRole('recepcionista');

        $this->postJson("/api/v1/users/{$target->id}/password/reset")->assertForbidden();

        $this->assertTrue(Hash::check('secret123', $target->fresh()->password));
    }

    public function test_non_super_admin_cannot_reset_super_admin_password(): void
    {
        $target = User::factory()->create();
        $target->assignRole('super-admin');

        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/users/{$target->id}/password/reset")
            ->assertForbidden()
            ->assertJsonPath('res', false);
    }

    public function test_reset_missing_user_returns_404(): void
    {
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/users/999999/password/reset')
            ->assertStatus(404)
            ->assertJsonPath('res', false);
    }
}
