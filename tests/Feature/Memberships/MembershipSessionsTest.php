<?php

namespace Tests\Feature\Memberships;

use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Services\MembershipSessionService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembershipSessionsTest extends TestCase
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

    private function membershipWithBalance(int $saldoInicial = 10, ?Branch $branch = null): Membership
    {
        $branch ??= Branch::factory()->create();

        $membership = Membership::factory()->create([
            'branch_id' => $branch->id,
            'total_sesiones_snapshot' => $saldoInicial,
        ]);

        app(MembershipSessionService::class)->credit(
            $membership,
            $saldoInicial,
            'Saldo inicial',
            $membership->created_by,
        );

        return $membership;
    }

    // ── Consulta de saldo y ledger ─────────────────────────

    public function test_sessions_endpoint_returns_balance_and_movements(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('super-admin');

        $response = $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.saldo', 10)
            ->assertJsonCount(1, 'data.movimientos.data');

        $this->assertSame('credit', $response->json('data.movimientos.data.0.tipo_movimiento'));
        $this->assertSame(10, $response->json('data.movimientos.data.0.cantidad'));
    }

    public function test_time_plan_contract_shows_zero_balance(): void
    {
        $branch = Branch::factory()->create();
        $membership = Membership::factory()->create([
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_TIEMPO,
            'total_sesiones_snapshot' => null,
            'fecha_fin' => now('America/La_Paz')->addDays(30)->toDateString(),
        ]);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertOk()
            ->assertJsonPath('data.saldo', 0)
            ->assertJsonCount(0, 'data.movimientos.data');
    }

    public function test_recepcionista_can_view_sessions(): void
    {
        $branch = Branch::factory()->create();
        $membership = $this->membershipWithBalance(10, $branch);
        $this->actingAsRole('recepcionista', $branch);

        $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertOk()
            ->assertJsonPath('data.saldo', 10);
    }

    public function test_entrenador_cannot_view_sessions(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('entrenador');

        $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertForbidden();
    }

    public function test_branch_admin_cannot_view_sessions_of_another_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $membership = $this->membershipWithBalance(10, $other);
        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertForbidden();
    }

    public function test_missing_membership_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/memberships/999999/sessions')->assertNotFound();
    }

    // ── Ajustes manuales ───────────────────────────────────

    public function test_admin_can_increase_sessions(): void
    {
        $membership = $this->membershipWithBalance(10);
        $user = $this->actingAsRole('admin-general');

        $response = $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 5,
            'direccion' => 'increase',
            'motivo' => 'Bonificación por referido',
        ])->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.saldo', 15);

        $movement = $response->json('data.movimiento');
        $this->assertSame('adjustment', $movement['tipo_movimiento']);
        $this->assertSame(5, $movement['cantidad']);
        $this->assertSame('Bonificación por referido', $movement['descripcion']);
        $this->assertSame($user->id, $movement['creado_por']);
    }

    public function test_admin_can_decrease_sessions_within_balance(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 3,
            'direccion' => 'decrease',
            'motivo' => 'Corrección de carga manual',
        ])->assertCreated()
            ->assertJsonPath('data.saldo', 7);
    }

    public function test_decrease_beyond_the_balance_is_rejected(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 11,
            'direccion' => 'decrease',
            'motivo' => 'Ajuste agresivo',
        ])->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertJsonPath('data.saldo', 10);
    }

    public function test_adjustment_requires_a_reason(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 1,
            'direccion' => 'increase',
        ])->assertUnprocessable()->assertJsonValidationErrors(['motivo']);
    }

    public function test_adjustment_amount_must_be_positive(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 0,
            'direccion' => 'increase',
            'motivo' => 'Cero',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad']);
    }

    public function test_adjustment_direction_must_be_valid(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 1,
            'direccion' => 'sideways',
            'motivo' => 'Inválido',
        ])->assertUnprocessable()->assertJsonValidationErrors(['direccion']);
    }

    public function test_recepcionista_cannot_adjust_sessions(): void
    {
        $branch = Branch::factory()->create();
        $membership = $this->membershipWithBalance(10, $branch);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 5,
            'direccion' => 'increase',
            'motivo' => 'Sin permiso',
        ])->assertForbidden();
    }

    // ── Restricciones por estado de la membresía ───────────

    public function test_suspended_membership_cannot_be_adjusted(): void
    {
        $membership = $this->membershipWithBalance(10);
        $membership->update(['estado' => Membership::ESTADO_SUSPENDIDO]);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 1,
            'direccion' => 'increase',
            'motivo' => 'Suspendida',
        ])->assertStatus(409);
    }

    public function test_cancelled_membership_cannot_be_adjusted(): void
    {
        $membership = $this->membershipWithBalance(10);
        $membership->update(['estado' => Membership::ESTADO_CANCELADO]);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 1,
            'direccion' => 'increase',
            'motivo' => 'Cancelada',
        ])->assertStatus(409);
    }

    public function test_expired_membership_cannot_be_adjusted(): void
    {
        $membership = $this->membershipWithBalance(10, null);
        $membership->update([
            'fecha_inicio' => now('America/La_Paz')->subDays(60)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->subDays(2)->toDateString(),
        ]);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 1,
            'direccion' => 'increase',
            'motivo' => 'Vencida',
        ])->assertStatus(409);
    }

    public function test_membership_not_yet_in_force_cannot_be_adjusted(): void
    {
        $membership = $this->membershipWithBalance(10);
        $membership->update([
            'estado' => Membership::ESTADO_PENDIENTE,
            'fecha_inicio' => now('America/La_Paz')->addDays(5)->toDateString(),
            'fecha_fin' => null,
        ]);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 1,
            'direccion' => 'increase',
            'motivo' => 'Pendiente',
        ])->assertStatus(409);
    }

    // ── Ledger y cálculo de saldo ──────────────────────────

    public function test_balance_accumulates_credit_adjustments_and_debits(): void
    {
        $branch = Branch::factory()->create();
        $membership = $this->membershipWithBalance(20, $branch);
        $service = app(MembershipSessionService::class);

        $this->actingAsRole('admin-general', $branch);
        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 5,
            'direccion' => 'increase',
            'motivo' => 'Extra',
        ])->assertCreated()->assertJsonPath('data.saldo', 25);

        // Debit is reserved for Attendance (not exposed via API yet).
        $service->debit($membership, 8, 'Asistencia registrada', $membership->created_by);
        $this->assertSame(17, $service->balance($membership->id));

        $this->getJson("/api/v1/memberships/{$membership->id}/sessions")
            ->assertOk()
            ->assertJsonPath('data.saldo', 17)
            ->assertJsonCount(3, 'data.movimientos.data');
    }

    public function test_debit_rejects_insufficient_balance(): void
    {
        $membership = $this->membershipWithBalance(5);
        $service = app(MembershipSessionService::class);

        $this->expectExceptionMessage('Saldo de sesiones insuficiente.');
        $service->debit($membership, 6, 'Asistencia', $membership->created_by);
    }

    public function test_debit_rejects_suspended_membership(): void
    {
        $membership = $this->membershipWithBalance(10);
        $membership->update(['estado' => Membership::ESTADO_SUSPENDIDO]);
        $service = app(MembershipSessionService::class);

        $this->expectExceptionMessage('La membresía está suspendida o cancelada; no se pueden modificar sus sesiones.');
        $service->debit($membership, 1, 'Asistencia', $membership->created_by);
    }

    public function test_adjustment_movements_are_recorded_with_signed_amounts(): void
    {
        $membership = $this->membershipWithBalance(10);
        $this->actingAsRole('admin-general');

        $this->postJson("/api/v1/memberships/{$membership->id}/sessions/adjustments", [
            'cantidad' => 4,
            'direccion' => 'decrease',
            'motivo' => 'Corrección',
        ])->assertCreated();

        $movement = $membership->movements()->latest('id')->first();
        $this->assertSame('adjustment', $movement->tipo_movimiento);
        $this->assertSame(-4, (int) $movement->cantidad);
    }
}
