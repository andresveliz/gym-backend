<?php

namespace Tests\Feature\Reports;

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

class AttendanceRangeReportTest extends TestCase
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

    public function test_attendances_report_returns_totals_and_breakdowns(): void
    {
        $branchX = Branch::factory()->create();
        $branchY = Branch::factory()->create();

        // Customer A: two entries at branch X today (one manual).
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
        Attendance::factory()->manual()->create([
            'customer_id' => $customerA->id,
            'membership_id' => $membershipA->id,
            'branch_id' => $branchX->id,
        ]);

        // Customer B: one entry yesterday at branch X.
        $customerB = Customer::factory()->create(['registro_branch_id' => $branchX->id]);
        $membershipB = Membership::factory()->create([
            'customer_id' => $customerB->id,
            'branch_id' => $branchX->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);
        Attendance::factory()->create([
            'customer_id' => $customerB->id,
            'membership_id' => $membershipB->id,
            'branch_id' => $branchX->id,
            'asistencia' => now('America/La_Paz')->subDay(),
        ]);

        // Customer C: one entry today at branch Y.
        $customerC = Customer::factory()->create(['registro_branch_id' => $branchY->id]);
        $membershipC = Membership::factory()->create([
            'customer_id' => $customerC->id,
            'branch_id' => $branchY->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);
        Attendance::factory()->create([
            'customer_id' => $customerC->id,
            'membership_id' => $membershipC->id,
            'branch_id' => $branchY->id,
        ]);

        $yesterday = now('America/La_Paz')->subDay()->toDateString();
        $today = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $response = $this->getJson("/api/v1/reports/attendances?fecha_inicio={$yesterday}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha_inicio', $yesterday)
            ->assertJsonPath('data.fecha_fin', $today)
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.clientes_unicos', 3)
            ->assertJsonPath('data.por_tipo_asistencia.teclado', 3)
            ->assertJsonPath('data.por_tipo_asistencia.manual', 1);

        $porDia = collect($response->json('data.por_dia'));
        $this->assertCount(2, $porDia);
        $this->assertSame($yesterday, $porDia[0]['fecha']);
        $this->assertSame(1, $porDia[0]['total']);
        $this->assertSame($today, $porDia[1]['fecha']);
        $this->assertSame(3, $porDia[1]['total']);

        $porSucursal = collect($response->json('data.por_sucursal'));
        $this->assertSame(3, $porSucursal->firstWhere('branch_id', $branchX->id)['total']);
        $this->assertSame(1, $porSucursal->firstWhere('branch_id', $branchY->id)['total']);
        $this->assertSame($branchX->name, $porSucursal->firstWhere('branch_id', $branchX->id)['name']);
    }

    public function test_attendances_report_filters_by_range(): void
    {
        $branch = Branch::factory()->create();
        $this->createAttendance($branch);
        $this->createAttendance($branch, ['asistencia' => now('America/La_Paz')->subDay()]);

        $yesterday = now('America/La_Paz')->subDay()->toDateString();
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/reports/attendances?fecha_inicio={$yesterday}&fecha_fin={$yesterday}")
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }

    public function test_attendances_report_defaults_to_last_seven_days(): void
    {
        $branch = Branch::factory()->create();
        $this->createAttendance($branch);
        $this->createAttendance($branch, ['asistencia' => now('America/La_Paz')->subDays(3)]);
        $this->createAttendance($branch, ['asistencia' => now('America/La_Paz')->subDays(10)]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/attendances')
            ->assertOk()
            ->assertJsonPath('data.fecha_inicio', now('America/La_Paz')->subDays(6)->toDateString())
            ->assertJsonPath('data.fecha_fin', now('America/La_Paz')->toDateString())
            ->assertJsonPath('data.total', 2);
    }

    public function test_attendances_report_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->createAttendance($own);
        $this->createAttendance($own);
        $this->createAttendance($other);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/attendances')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.clientes_unicos', 2);
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/reports/attendances?branch_id={$other->id}")->assertForbidden();
    }

    public function test_rejects_inverted_date_range(): void
    {
        $this->actingAsRole('super-admin');

        $tomorrow = now('America/La_Paz')->addDay()->toDateString();
        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/attendances?fecha_inicio={$tomorrow}&fecha_fin={$today}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_entrenador_cannot_view_attendance_report(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/attendances')->assertForbidden();
    }

    public function test_auditor_can_view_attendance_report(): void
    {
        $branch = Branch::factory()->create();
        $this->createAttendance($branch);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/attendances')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }
}
