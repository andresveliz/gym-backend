<?php

namespace Tests\Feature\Attendance;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceTodaySummaryTest extends TestCase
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

    private function createAttendance(Branch $branch, array $overrides = []): Attendance
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $membership = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);

        return Attendance::factory()->create([
            'customer_id' => $customer->id,
            'membership_id' => $membership->id,
            'branch_id' => $branch->id,
        ] + $overrides);
    }

    // ── Asistencias de hoy ─────────────────────────────────

    public function test_today_returns_only_current_day_entries(): void
    {
        $branch = Branch::factory()->create();
        $today = $this->createAttendance($branch, [
            'asistencia' => now('America/La_Paz'),
        ]);
        $this->createAttendance($branch, [
            'asistencia' => now('America/La_Paz')->subDays(1),
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/today')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $today->id);
    }

    public function test_today_is_scoped_to_allowed_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->createAttendance($own, ['asistencia' => now('America/La_Paz')]);
        $this->createAttendance($other, ['asistencia' => now('America/La_Paz')]);

        $this->actingAsRole('recepcionista', $own);

        $this->getJson('/api/v1/attendances/today')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_entrenador_cannot_list_today_entries(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/attendances/today')->assertForbidden();
    }

    // ── Resumen diario ─────────────────────────────────────

    public function test_summary_reports_totals_unique_customers_and_breakdowns(): void
    {
        $branchX = Branch::factory()->create();
        $branchY = Branch::factory()->create();

        // Customer A: two check-ins at branch X.
        $customerA = Customer::factory()->create(['registro_branch_id' => $branchX->id]);
        $membershipA = Membership::factory()->create([
            'customer_id' => $customerA->id,
            'branch_id' => $branchX->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);
        Attendance::factory()->create([
            'customer_id' => $customerA->id,
            'membership_id' => $membershipA->id,
            'branch_id' => $branchX->id,
        ]);
        Attendance::factory()->create([
            'customer_id' => $customerA->id,
            'membership_id' => $membershipA->id,
            'branch_id' => $branchX->id,
        ]);

        // Customer B: one manual entry at branch X.
        $customerB = Customer::factory()->create(['registro_branch_id' => $branchX->id]);
        $membershipB = Membership::factory()->create([
            'customer_id' => $customerB->id,
            'branch_id' => $branchX->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_TIEMPO,
        ]);
        Attendance::factory()->manual()->create([
            'customer_id' => $customerB->id,
            'membership_id' => $membershipB->id,
            'branch_id' => $branchX->id,
        ]);

        // Customer C: one entry at branch Y.
        $customerC = Customer::factory()->create(['registro_branch_id' => $branchY->id]);
        $membershipC = Membership::factory()->create([
            'customer_id' => $customerC->id,
            'branch_id' => $branchY->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_HIBRIDO,
        ]);
        Attendance::factory()->create([
            'customer_id' => $customerC->id,
            'membership_id' => $membershipC->id,
            'branch_id' => $branchY->id,
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/summary')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha', now('America/La_Paz')->toDateString())
            ->assertJsonPath('data.total_ingresos', 4)
            ->assertJsonPath('data.clientes_unicos', 3)
            ->assertJsonPath('data.ingresos_manuales', 1)
            ->assertJsonPath('data.por_tipo_membresia.por_sesion', 2)
            ->assertJsonPath('data.por_tipo_membresia.por_tiempo', 1)
            ->assertJsonPath('data.por_tipo_membresia.hibrido', 1);

        $porSucursal = collect($this->getJson('/api/v1/attendances/summary')->json('data.por_sucursal'));
        $totals = $porSucursal->pluck('total', 'branch_id');
        $this->assertSame(3, $totals[$branchX->id]);
        $this->assertSame(1, $totals[$branchY->id]);
        $this->assertSame($branchX->name, $porSucursal->firstWhere('branch_id', $branchX->id)['name']);
    }

    public function test_summary_counts_unique_customers_not_rows(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $membership = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);

        Attendance::factory()->count(3)->create([
            'customer_id' => $customer->id,
            'membership_id' => $membership->id,
            'branch_id' => $branch->id,
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/summary')
            ->assertJsonPath('data.total_ingresos', 3)
            ->assertJsonPath('data.clientes_unicos', 1);
    }

    public function test_summary_accepts_a_specific_date(): void
    {
        $branch = Branch::factory()->create();
        $yesterday = now('America/La_Paz')->subDay()->toDateString();
        $this->createAttendance($branch, [
            'asistencia' => now('America/La_Paz')->subDay(),
        ]);
        $this->createAttendance($branch);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/summary?fecha='.$yesterday)
            ->assertOk()
            ->assertJsonPath('data.fecha', $yesterday)
            ->assertJsonPath('data.total_ingresos', 1);
    }

    public function test_summary_is_scoped_to_allowed_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->createAttendance($own);
        $this->createAttendance($own);
        $this->createAttendance($other);

        $this->actingAsRole('recepcionista', $own);

        $this->getJson('/api/v1/attendances/summary')
            ->assertOk()
            ->assertJsonPath('data.total_ingresos', 2)
            ->assertJsonPath('data.clientes_unicos', 2);
    }

    public function test_summary_rejects_invalid_date(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/summary?fecha=no-una-fecha')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha']);
    }

    public function test_entrenador_cannot_view_summary(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/attendances/summary')->assertForbidden();
    }

    public function test_auditor_can_view_summary(): void
    {
        $branch = Branch::factory()->create();
        $this->createAttendance($branch);
        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/attendances/summary')
            ->assertOk()
            ->assertJsonPath('data.total_ingresos', 1);
    }
}
