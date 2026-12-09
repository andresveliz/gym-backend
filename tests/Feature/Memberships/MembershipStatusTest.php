<?php

namespace Tests\Feature\Memberships;

use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Models\Membership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembershipStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function actingAsRole(string $role, ?Branch $branch = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        if ($branch) {
            $user->branches()->attach($branch->id, ['is_default' => true]);
        }

        Sanctum::actingAs($user);

        return $user;
    }

    private function patchStatus(Membership $membership, string $estado): TestResponse
    {
        return $this->patchJson("/api/v1/memberships/{$membership->id}/status", [
            'estado' => $estado,
        ]);
    }

    // ── Máquina de estados ─────────────────────────────────

    public function test_pending_membership_can_be_activated(): void
    {
        $membership = Membership::factory()->pending()->create();

        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'activo')
            ->assertOk()
            ->assertJsonPath('data.estado', 'activo');

        $this->assertDatabaseHas('memberships', ['id' => $membership->id, 'estado' => 'activo']);
    }

    public function test_active_membership_can_be_suspended_and_reactivated(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'suspendido')
            ->assertOk()
            ->assertJsonPath('data.estado', 'suspendido');

        $this->patchStatus($membership->fresh(), 'activo')
            ->assertOk()
            ->assertJsonPath('data.estado', 'activo');
    }

    public function test_active_membership_can_be_cancelled(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'cancelado')
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelado');
    }

    public function test_expired_status_cannot_be_set_manually(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'expirado')
            ->assertStatus(422)
            ->assertJsonPath('res', false);

        $this->assertDatabaseHas('memberships', ['id' => $membership->id, 'estado' => 'activo']);
    }

    public function test_cancelled_membership_is_terminal(): void
    {
        $membership = Membership::factory()->cancelled()->create();
        $this->actingAsRole('super-admin');

        foreach (['pendiente', 'activo', 'suspendido'] as $estado) {
            $this->patchStatus($membership->fresh(), $estado)
                ->assertStatus(409)
                ->assertJsonPath('res', false);
        }

        $this->assertDatabaseHas('memberships', ['id' => $membership->id, 'estado' => 'cancelado']);
    }

    public function test_expired_membership_cannot_be_reactivated(): void
    {
        $membership = Membership::factory()->suspended()->create([
            'fecha_inicio' => now('America/La_Paz')->subDays(60)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->subDays(5)->toDateString(),
        ]);
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'activo')
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertDatabaseHas('memberships', ['id' => $membership->id, 'estado' => 'suspendido']);
    }

    public function test_same_state_transition_is_rejected(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'activo')
            ->assertStatus(409)
            ->assertJsonPath('res', false);
    }

    public function test_suspended_membership_can_be_cancelled(): void
    {
        $membership = Membership::factory()->suspended()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'cancelado')
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelado');
    }

    public function test_pending_membership_can_be_suspended(): void
    {
        $membership = Membership::factory()->pending()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'suspendido')
            ->assertOk()
            ->assertJsonPath('data.estado', 'suspendido');
    }

    // ── Permisos y alcance por sucursal ────────────────────

    public function test_recepcionista_can_change_membership_status(): void
    {
        $branch = Branch::factory()->create();
        $membership = Membership::factory()->create(['branch_id' => $branch->id]);
        $this->actingAsRole('recepcionista', $branch);

        $this->patchStatus($membership, 'suspendido')
            ->assertOk()
            ->assertJsonPath('data.estado', 'suspendido');
    }

    public function test_entrenador_cannot_change_membership_status(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('entrenador');

        $this->patchStatus($membership, 'suspendido')->assertForbidden();
    }

    public function test_auditor_cannot_change_membership_status(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('auditor');

        $this->patchStatus($membership, 'suspendido')->assertForbidden();
    }

    public function test_branch_admin_cannot_change_status_of_another_branch_membership(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $membership = Membership::factory()->create(['branch_id' => $other->id]);
        $this->actingAsRole('admin-sucursal', $own);

        $this->patchStatus($membership, 'suspendido')->assertForbidden();
    }

    public function test_invalid_status_value_is_rejected(): void
    {
        $membership = Membership::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchStatus($membership, 'vencido')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estado']);
    }

    public function test_missing_membership_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->patchJson('/api/v1/memberships/999999/status', ['estado' => 'activo'])
            ->assertNotFound();
    }

    public function test_status_change_requires_authentication(): void
    {
        $this->patchJson('/api/v1/memberships/1/status', ['estado' => 'activo'])
            ->assertUnauthorized();
    }
}
