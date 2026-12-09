<?php

namespace Tests\Feature\Memberships;

use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembershipPlanCrudTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function validPayload(?Branch $branch = null): array
    {
        return [
            'branch_id' => $branch?->id,
            'nombre' => 'Plan Mensual',
            'descripcion' => 'Acceso ilimitado por tiempo',
            'tipo_membresia' => 'por_tiempo',
            'dias_duracion' => 30,
            'precio' => 150,
            'access_scope' => 'all_branches',
            'estado' => 'activo',
        ];
    }

    // ── Registro ───────────────────────────────────────────

    public function test_super_admin_can_create_a_global_plan(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/membership-plans', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.nombre', 'Plan Mensual')
            ->assertJsonPath('data.branch_id', null)
            ->assertJsonPath('data.dias_duracion', 30);

        $this->assertDatabaseHas('membership_plans', [
            'nombre' => 'Plan Mensual',
            'branch_id' => null,
            'estado' => 'activo',
        ]);
    }

    public function test_recepcionista_cannot_create_a_plan(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/membership-plans', $this->validPayload($branch))
            ->assertForbidden();

        $this->assertDatabaseMissing('membership_plans', ['nombre' => 'Plan Mensual']);
    }

    public function test_branch_admin_cannot_create_a_global_plan(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('admin-sucursal', $branch);

        $this->postJson('/api/v1/membership-plans', $this->validPayload(null))
            ->assertForbidden();

        $this->assertDatabaseMissing('membership_plans', ['nombre' => 'Plan Mensual']);
    }

    public function test_branch_admin_can_create_a_plan_for_their_branch(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('admin-sucursal', $branch);

        $this->postJson('/api/v1/membership-plans', $this->validPayload($branch))
            ->assertCreated()
            ->assertJsonPath('data.branch_id', $branch->id);
    }

    public function test_branch_admin_cannot_create_a_plan_for_another_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->actingAsRole('admin-sucursal', $own);

        $this->postJson('/api/v1/membership-plans', $this->validPayload($other))
            ->assertForbidden();

        $this->assertDatabaseMissing('membership_plans', ['nombre' => 'Plan Mensual']);
    }

    // ── Validación y normalización ─────────────────────────

    public function test_por_tiempo_plan_requires_duration(): void
    {
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload();
        unset($payload['dias_duracion']);

        $this->postJson('/api/v1/membership-plans', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dias_duracion']);
    }

    public function test_por_sesion_plan_requires_session_count(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/membership-plans', [
            'branch_id' => null,
            'nombre' => 'Plan Sesiones',
            'tipo_membresia' => 'por_sesion',
            'dias_duracion' => 30,
            'total_sesiones' => 12,
            'precio' => 100,
        ])->assertCreated()->assertJsonPath('data.dias_duracion', 30);
    }

    public function test_por_sesion_plan_requires_duration(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/membership-plans', [
            'branch_id' => null,
            'nombre' => 'Plan Sesiones',
            'tipo_membresia' => 'por_sesion',
            'total_sesiones' => 12,
            'precio' => 100,
        ])->assertUnprocessable()->assertJsonValidationErrors(['dias_duracion']);
    }

    public function test_hybrid_plan_requires_both_duration_and_sessions(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/membership-plans', [
            'branch_id' => null,
            'nombre' => 'Plan Híbrido',
            'tipo_membresia' => 'hibrido',
            'dias_duracion' => 30,
            'precio' => 200,
        ])->assertUnprocessable()->assertJsonValidationErrors(['total_sesiones']);
    }

    public function test_por_sesion_keeps_duration(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/membership-plans', [
            'branch_id' => null,
            'nombre' => 'Plan Sesiones',
            'tipo_membresia' => 'por_sesion',
            'dias_duracion' => 30,
            'total_sesiones' => 12,
            'precio' => 100,
        ])->assertCreated();

        $this->assertDatabaseHas('membership_plans', [
            'nombre' => 'Plan Sesiones',
            'dias_duracion' => 30,
            'total_sesiones' => 12,
        ]);
    }

    public function test_por_tiempo_normalizes_sessions_to_null(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/membership-plans', [
            'branch_id' => null,
            'nombre' => 'Plan Tiempo',
            'tipo_membresia' => 'por_tiempo',
            'dias_duracion' => 15,
            'total_sesiones' => 99,
            'precio' => 100,
        ])->assertCreated();

        $this->assertDatabaseHas('membership_plans', [
            'nombre' => 'Plan Tiempo',
            'dias_duracion' => 15,
            'total_sesiones' => null,
        ]);
    }

    public function test_negative_price_is_rejected(): void
    {
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload();
        $payload['precio'] = -5;

        $this->postJson('/api/v1/membership-plans', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precio']);
    }

    public function test_zero_price_is_rejected(): void
    {
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload();
        $payload['precio'] = 0;

        $this->postJson('/api/v1/membership-plans', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precio']);

        $this->assertDatabaseMissing('membership_plans', ['nombre' => 'Plan Mensual']);
    }

    public function test_updating_a_plan_to_zero_price_is_rejected(): void
    {
        $plan = MembershipPlan::factory()->create(['precio' => 100]);
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/membership-plans/{$plan->id}", ['precio' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precio']);

        $this->assertDatabaseHas('membership_plans', ['id' => $plan->id, 'precio' => 100]);
    }

    // ── Listado y detalle ──────────────────────────────────

    public function test_list_shows_global_and_accessible_branch_plans(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();

        MembershipPlan::factory()->create(['nombre' => 'Global', 'branch_id' => null]);
        MembershipPlan::factory()->create(['nombre' => 'Propio', 'branch_id' => $branch->id]);
        MembershipPlan::factory()->create(['nombre' => 'Ajeno', 'branch_id' => $other->id]);

        $this->actingAsRole('recepcionista', $branch);

        $response = $this->getJson('/api/v1/membership-plans')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(2, 'data.data');

        $names = collect($response->json('data.data'))->pluck('nombre')->all();
        $this->assertEqualsCanonicalizing(['Global', 'Propio'], $names);
    }

    public function test_list_defaults_to_active_plans(): void
    {
        MembershipPlan::factory()->create(['nombre' => 'Activo']);
        MembershipPlan::factory()->inactive()->create(['nombre' => 'Inactivo']);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/membership-plans')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'Activo');
    }

    public function test_list_can_filter_inactive_plans(): void
    {
        MembershipPlan::factory()->inactive()->create(['nombre' => 'Inactivo']);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/membership-plans?estado=inactivo')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'Inactivo');
    }

    public function test_list_requires_permission(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/membership-plans')->assertForbidden();
    }

    public function test_branch_admin_sees_a_global_plan_detail(): void
    {
        $branch = Branch::factory()->create();
        $plan = MembershipPlan::factory()->create(['branch_id' => null]);

        $this->actingAsRole('admin-sucursal', $branch);

        $this->getJson("/api/v1/membership-plans/{$plan->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $plan->id);
    }

    public function test_branch_admin_cannot_see_another_branch_plan(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $plan = MembershipPlan::factory()->create(['branch_id' => $other->id]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/membership-plans/{$plan->id}")->assertForbidden();
    }

    public function test_missing_plan_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/membership-plans/999999')->assertNotFound();
    }

    // ── Edición ────────────────────────────────────────────

    public function test_branch_admin_can_update_their_plan(): void
    {
        $branch = Branch::factory()->create();
        $plan = MembershipPlan::factory()->create(['branch_id' => $branch->id, 'precio' => 100]);

        $this->actingAsRole('admin-sucursal', $branch);

        $this->putJson("/api/v1/membership-plans/{$plan->id}", [
            'precio' => 180,
            'nombre' => 'Plan Actualizado',
        ])->assertOk()->assertJsonPath('data.precio', 180);

        $this->assertDatabaseHas('membership_plans', [
            'id' => $plan->id,
            'precio' => 180,
            'nombre' => 'Plan Actualizado',
        ]);
    }

    public function test_branch_admin_cannot_update_a_global_plan(): void
    {
        $branch = Branch::factory()->create();
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);

        $this->actingAsRole('admin-sucursal', $branch);

        $this->putJson("/api/v1/membership-plans/{$plan->id}", ['precio' => 999])
            ->assertForbidden();

        $this->assertDatabaseHas('membership_plans', ['id' => $plan->id, 'precio' => 100]);
    }

    public function test_editing_a_plan_does_not_change_existing_membership_snapshots(): void
    {
        $branch = Branch::factory()->create();
        $plan = MembershipPlan::factory()->create([
            'branch_id' => $branch->id,
            'total_sesiones' => 10,
            'precio' => 100,
        ]);
        $membership = Membership::factory()->create([
            'membership_plan_id' => $plan->id,
            'branch_id' => $branch->id,
            'total_sesiones_snapshot' => 10,
            'precio_original' => 100,
        ]);

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/membership-plans/{$plan->id}", [
            'total_sesiones' => 50,
            'precio' => 300,
        ])->assertOk();

        $membership->refresh();
        $this->assertSame(10, (int) $membership->total_sesiones_snapshot);
        $this->assertSame(100.0, (float) $membership->precio_original);
    }

    // ── Estado ─────────────────────────────────────────────

    public function test_plan_status_can_be_changed(): void
    {
        $branch = Branch::factory()->create();
        $plan = MembershipPlan::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('admin-sucursal', $branch);

        $this->patchJson("/api/v1/membership-plans/{$plan->id}/status", [
            'estado' => 'inactivo',
        ])->assertOk()->assertJsonPath('data.estado', 'inactivo');

        $this->assertDatabaseHas('membership_plans', ['id' => $plan->id, 'estado' => 'inactivo']);
    }

    public function test_invalid_plan_status_is_rejected(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/membership-plans/{$plan->id}/status", [
            'estado' => 'eliminado',
        ])->assertUnprocessable()->assertJsonValidationErrors(['estado']);
    }

    public function test_entrenador_cannot_change_plan_status(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('entrenador');

        $this->patchJson("/api/v1/membership-plans/{$plan->id}/status", [
            'estado' => 'inactivo',
        ])->assertForbidden();
    }

    // ── Autenticación ──────────────────────────────────────

    public function test_plan_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/membership-plans')->assertUnauthorized();
        $this->postJson('/api/v1/membership-plans', [])->assertUnauthorized();
    }
}
