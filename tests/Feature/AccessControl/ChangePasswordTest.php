<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_user_can_change_own_password(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'secret123',
            'new_password' => 'nueva1234',
        ])->assertOk()->assertJsonPath('res', true);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'nueva1234',
        ])->assertOk();
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'otra-cosa',
            'new_password' => 'nueva1234',
        ])->assertStatus(422)->assertJsonPath('res', false);

        $this->assertTrue(Hash::check('secret123', $user->fresh()->password));
    }

    public function test_new_password_must_differ_from_current(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'secret123',
            'new_password' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['new_password']);
    }

    public function test_new_password_requires_min_eight_characters(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'secret123',
            'new_password' => 'corta1',
        ])->assertStatus(422)->assertJsonValidationErrors(['new_password']);
    }

    public function test_change_password_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'secret123',
            'new_password' => 'nueva1234',
        ])->assertUnauthorized();
    }

    public function test_login_returns_must_change_password_flag(): void
    {
        $user = User::factory()->create([
            'password' => '12345678',
            'must_change_password' => true,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => '12345678',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.must_change_password', true);
    }

    public function test_forced_change_flow_blocks_access_until_password_changed(): void
    {
        $user = User::factory()->create([
            'password' => '12345678',
            'must_change_password' => true,
        ]);
        $user->assignRole('recepcionista');
        Sanctum::actingAs($user);

        // Blocked routes while the flag is set.
        $this->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertJsonPath('res', false)
            ->assertJsonPath('message', 'Debe cambiar su contraseña antes de continuar.');

        // Exempt routes stay reachable.
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->postJson('/api/v1/auth/logout')->assertOk();

        // Changing the password clears the flag and unlocks access.
        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => '12345678',
            'new_password' => 'nueva1234',
        ])->assertOk();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->getJson('/api/v1/users')->assertOk()->assertJsonPath('res', true);
    }

    public function test_forced_change_rejects_reusing_the_default_password(): void
    {
        $user = User::factory()->create([
            'password' => '12345678',
            'must_change_password' => true,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => '12345678',
            'new_password' => '12345678',
        ])->assertStatus(422)->assertJsonValidationErrors(['new_password']);

        $this->assertTrue($user->fresh()->must_change_password);
    }
}
