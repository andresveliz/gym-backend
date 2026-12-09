<?php

namespace Tests\Feature\Reports;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardReportTest extends TestCase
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

    public function test_dashboard_returns_kpis_series_and_distribution(): void
    {
        $branch = Branch::factory()->create();
        $customerA = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $customerB = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $membershipA = Membership::factory()->create([
            'customer_id' => $customerA->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);
        Membership::factory()->create([
            'customer_id' => $customerB->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_TIEMPO,
        ]);

        Attendance::factory()->create([
            'customer_id' => $customerA->id,
            'membership_id' => $membershipA->id,
            'branch_id' => $branch->id,
            'asistencia' => now('America/La_Paz'),
        ]);

        Payment::factory()->create([
            'membership_id' => $membershipA->id,
            'branch_id' => $branch->id,
            'importe' => 150,
            'fecha_pago' => now('America/La_Paz'),
        ]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha', now('America/La_Paz')->toDateString())
            ->assertJsonPath('data.clientes_registrados', 2)
            ->assertJsonPath('data.membresias_activas', 2)
            ->assertJsonPath('data.asistencias_dia', 1)
            ->assertJsonPath('data.distribucion_membresias.por_sesion', 1)
            ->assertJsonPath('data.distribucion_membresias.por_tiempo', 1);

        $this->assertEquals(150, $response->json('data.ingresos_mes'));

        $serie = $response->json('data.serie_asistencia_semana');
        $this->assertCount(7, $serie);
        $this->assertSame(now('America/La_Paz')->subDays(6)->toDateString(), $serie[0]['fecha']);
        $this->assertSame(now('America/La_Paz')->toDateString(), $serie[6]['fecha']);
        $this->assertSame(1, $serie[6]['total']);
    }

    public function test_dashboard_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $ownCustomer = Customer::factory()->create(['registro_branch_id' => $own->id]);
        $otherCustomer = Customer::factory()->create(['registro_branch_id' => $other->id]);

        Membership::factory()->create(['customer_id' => $ownCustomer->id, 'branch_id' => $own->id]);
        Membership::factory()->create(['customer_id' => $otherCustomer->id, 'branch_id' => $other->id]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('data.clientes_registrados', 1)
            ->assertJsonPath('data.membresias_activas', 1);
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/dashboard?branch_id='.$other->id)
            ->assertForbidden();
    }

    public function test_entrenador_cannot_view_dashboard(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/dashboard')->assertForbidden();
    }

    public function test_recepcionista_cannot_view_dashboard(): void
    {
        $this->actingAsRole('recepcionista');

        $this->getJson('/api/v1/reports/dashboard')->assertForbidden();
    }

    public function test_auditor_can_view_dashboard(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        Membership::factory()->create(['customer_id' => $customer->id, 'branch_id' => $branch->id]);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('data.clientes_registrados', 1);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/reports/dashboard')->assertUnauthorized();
    }

    public function test_rejects_invalid_date(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/dashboard?fecha=no-una-fecha')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha']);
    }
}
