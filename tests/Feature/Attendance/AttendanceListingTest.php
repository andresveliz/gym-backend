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

class AttendanceListingTest extends TestCase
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

    // ── Listado general ────────────────────────────────────

    public function test_super_admin_can_list_all_attendances(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $this->createAttendance($branchA);
        $this->createAttendance($branchB);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_recepcionista_only_sees_own_branch_attendances(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->createAttendance($own);
        $this->createAttendance($other);

        $this->actingAsRole('recepcionista', $own);

        $response = $this->getJson('/api/v1/attendances')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $this->assertSame($own->id, $response->json('data.data.0.branch_id'));
    }

    public function test_branch_admin_scoping_overrides_branch_filter(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->createAttendance($own);
        $this->createAttendance($other);

        $this->actingAsRole('admin-sucursal', $own);

        // The filter points at another branch, but scope still applies.
        $this->getJson("/api/v1/attendances?branch_id={$other->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.data');
    }

    public function test_admin_general_sees_all_branches(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $this->createAttendance($branchA);
        $this->createAttendance($branchB);

        $this->actingAsRole('admin-general');

        $this->getJson('/api/v1/attendances')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');
    }

    public function test_entrenador_cannot_list_attendances(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/attendances')->assertForbidden();
    }

    // ── Filtros ────────────────────────────────────────────

    public function test_filter_by_entry_type(): void
    {
        $branch = Branch::factory()->create();
        $this->createAttendance($branch, ['tipo_asistencia' => 'teclado']);
        $this->createAttendance($branch, ['tipo_asistencia' => 'manual']);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances?tipo_asistencia=manual')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_filter_by_customer_code(): void
    {
        $branch = Branch::factory()->create();
        $target = $this->createAttendance($branch);
        $this->createAttendance($branch);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances?codigo='.$target->customer->codigo)
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $target->id);
    }

    public function test_filter_by_date_range(): void
    {
        $branch = Branch::factory()->create();
        $today = $this->createAttendance($branch, [
            'asistencia' => now('America/La_Paz'),
        ]);
        $this->createAttendance($branch, [
            'asistencia' => now('America/La_Paz')->subDays(10),
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances?fecha_inicio='.now('America/La_Paz')->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $today->id);
    }

    // ── Detalle ────────────────────────────────────────────

    public function test_attendance_detail_includes_customer_and_membership(): void
    {
        $branch = Branch::factory()->create();
        $attendance = $this->createAttendance($branch);

        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/attendances/{$attendance->id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonPath('data.customer.id', $attendance->customer_id)
            ->assertJsonPath('data.membership.id', $attendance->membership_id)
            ->assertJsonPath('data.branch.id', $branch->id);
    }

    public function test_missing_attendance_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/999999')->assertNotFound();
    }

    public function test_recepcionista_cannot_view_attendance_of_another_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $attendance = $this->createAttendance($other);

        $this->actingAsRole('recepcionista', $own);

        $this->getJson("/api/v1/attendances/{$attendance->id}")->assertForbidden();
    }

    public function test_recepcionista_can_view_own_branch_attendance(): void
    {
        $own = Branch::factory()->create();
        $attendance = $this->createAttendance($own);

        $this->actingAsRole('recepcionista', $own);

        $this->getJson("/api/v1/attendances/{$attendance->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $attendance->id);
    }

    // ── Historial por cliente ──────────────────────────────

    public function test_customer_history_returns_only_that_customer_entries(): void
    {
        $branch = Branch::factory()->create();
        $first = $this->createAttendance($branch);
        $this->createAttendance($branch);
        // Second attendance for the same customer:
        Attendance::factory()->create([
            'customer_id' => $first->customer_id,
            'membership_id' => $first->membership_id,
            'branch_id' => $branch->id,
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/attendances/customer/{$first->customer_id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_customer_history_of_missing_customer_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/attendances/customer/999999')->assertNotFound();
    }

    public function test_customer_history_is_scoped_to_allowed_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        // Registered at the recepcionista's branch (so the customer may
        // be viewed), but the attendance happened at another branch.
        $customer = Customer::factory()->create(['registro_branch_id' => $own->id]);
        $membership = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $other->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
        ]);
        Attendance::factory()->create([
            'customer_id' => $customer->id,
            'membership_id' => $membership->id,
            'branch_id' => $other->id,
        ]);

        $this->actingAsRole('recepcionista', $own);

        $this->getJson("/api/v1/attendances/customer/{$customer->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.data');
    }
}
