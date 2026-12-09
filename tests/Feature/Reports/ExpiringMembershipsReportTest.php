<?php

namespace Tests\Feature\Reports;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpiringMembershipsReportTest extends TestCase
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

    private function createMembership(Branch $branch, array $overrides = []): Membership
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        return Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
        ] + $overrides);
    }

    public function test_lists_memberships_expiring_within_the_window(): void
    {
        $branch = Branch::factory()->create();
        $hoy = now('America/La_Paz')->toDateString();

        $dueToday = $this->createMembership($branch, [
            'fecha_fin' => $hoy,
            'estado' => Membership::ESTADO_ACTIVO,
        ]);
        $dueInTen = $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->addDays(10)->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);
        // Outside the default 30-day window.
        $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->addDays(31)->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/memberships-expiring')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha', $hoy)
            ->assertJsonPath('data.dias', 30)
            ->assertJsonPath('data.total_por_vencer', 2)
            ->assertJsonPath('data.total_expiradas', 0);

        $porVencer = $response->json('data.por_vencer');
        $this->assertCount(2, $porVencer);

        // Ordered by fecha_fin ascending: today first.
        $this->assertSame($dueToday->id, $porVencer[0]['id']);
        $this->assertSame($hoy, $porVencer[0]['fecha_fin']);
        $this->assertSame(0, $porVencer[0]['dias_restantes']);
        $this->assertSame($dueToday->customer_id, $porVencer[0]['customer']['id']);
        $this->assertSame($branch->id, $porVencer[0]['branch']['id']);
        $this->assertSame(Membership::ESTADO_ACTIVO, $porVencer[0]['estado']);

        $this->assertSame($dueInTen->id, $porVencer[1]['id']);
        $this->assertSame(10, $porVencer[1]['dias_restantes']);
    }

    public function test_lists_expired_memberships(): void
    {
        $branch = Branch::factory()->create();
        $hoy = now('America/La_Paz')->toDateString();

        // estado expirado with a past fecha_fin.
        $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->subDays(5)->toDateString(),
            'estado' => Membership::ESTADO_EXPIRADO,
        ]);
        // Still active but fecha_fin already passed (lapsed).
        $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->subDay()->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);
        // Active without fecha_fin: never expires, not reported.
        $this->createMembership($branch, [
            'fecha_fin' => null,
            'estado' => Membership::ESTADO_ACTIVO,
        ]);
        // Cancelled memberships are not "expired".
        $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->subDays(3)->toDateString(),
            'estado' => Membership::ESTADO_CANCELADO,
        ]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/memberships-expiring')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 0)
            ->assertJsonPath('data.total_expiradas', 2);

        $expiradas = $response->json('data.expiradas');
        $this->assertCount(2, $expiradas);

        // Ordered by fecha_fin descending: the lapsed active one first.
        $this->assertSame(Membership::ESTADO_ACTIVO, $expiradas[0]['estado']);
        $this->assertSame(1, $expiradas[0]['dias_vencida']);
        $this->assertSame(Membership::ESTADO_EXPIRADO, $expiradas[1]['estado']);
        $this->assertSame(5, $expiradas[1]['dias_vencida']);
        $this->assertArrayNotHasKey('dias_restantes', $expiradas[0]);
    }

    public function test_custom_window_respects_dias(): void
    {
        $branch = Branch::factory()->create();
        $dueInTen = $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->addDays(10)->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/memberships-expiring?dias=7')
            ->assertOk()
            ->assertJsonPath('data.dias', 7)
            ->assertJsonPath('data.total_por_vencer', 0);

        $this->getJson('/api/v1/reports/memberships-expiring?dias=10')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 1)
            ->assertJsonPath('data.por_vencer.0.id', $dueInTen->id);
    }

    public function test_rejects_out_of_range_dias(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/memberships-expiring?dias=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dias']);

        $this->getJson('/api/v1/reports/memberships-expiring?dias=400')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dias']);
    }

    public function test_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->createMembership($own, [
            'fecha_fin' => now('America/La_Paz')->addDays(5)->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);
        $this->createMembership($other, [
            'fecha_fin' => now('America/La_Paz')->addDays(5)->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/memberships-expiring')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 1);
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/reports/memberships-expiring?branch_id={$other->id}")
            ->assertForbidden();
    }

    public function test_entrenador_cannot_view_expiring_report(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/memberships-expiring')->assertForbidden();
    }

    public function test_auditor_can_view_expiring_report(): void
    {
        $branch = Branch::factory()->create();
        $this->createMembership($branch, [
            'fecha_fin' => now('America/La_Paz')->addDays(3)->toDateString(),
            'estado' => Membership::ESTADO_ACTIVO,
        ]);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/memberships-expiring')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 1);
    }
}
