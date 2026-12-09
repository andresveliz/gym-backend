<?php

namespace Tests\Feature\Attendance;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\MembershipSessionMovement;
use App\Domains\Memberships\Services\MembershipSessionService;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceCheckInTest extends TestCase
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

    private function customerWithSessionMembership(Branch $branch, int $sessions = 10): Customer
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $membership = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'total_sesiones_snapshot' => $sessions,
            'fecha_inicio' => now('America/La_Paz')->subDays(5)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(25)->toDateString(),
        ]);

        app(MembershipSessionService::class)->credit(
            $membership,
            $sessions,
            'Saldo inicial',
            $membership->created_by,
        );

        return $customer;
    }

    private function payload(Customer $customer, Branch $branch, string $key = 'check-in-key-0001'): array
    {
        return [
            'ci' => $customer->ci,
            'branch_id' => $branch->id,
            'idempotency_key' => $key,
        ];
    }

    private function membershipOf(Customer $customer): Membership
    {
        return Membership::query()
            ->where('customer_id', $customer->id)
            ->orderBy('id')
            ->firstOrFail();
    }

    // ── Flujo feliz ────────────────────────────────────────

    public function test_check_in_registers_attendance_and_debits_one_session(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $user = $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.tipo_asistencia', 'teclado')
            ->assertJsonPath('data.session_consumida', true)
            ->assertJsonPath('data.saldo_sesiones', 9)
            ->assertJsonPath('data.customer.codigo', $customer->codigo)
            ->assertJsonPath('data.branch.id', $branch->id);

        $attendanceId = $response->json('data.attendance_id');

        $this->assertDatabaseHas('attendances', [
            'id' => $attendanceId,
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_asistencia' => 'teclado',
            'session_consumida' => true,
            'registrado_por' => $user->id,
        ]);

        $membership = $this->membershipOf($customer);
        $this->assertSame(9, app(MembershipSessionService::class)->balance($membership->id));
        $this->assertSame(1, $membership->movements()->where('tipo_movimiento', 'debit')->count());
    }

    public function test_time_membership_does_not_consume_sessions(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_TIEMPO,
            'total_sesiones_snapshot' => null,
            'fecha_inicio' => now('America/La_Paz')->subDays(5)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(25)->toDateString(),
        ]);

        $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertCreated()
            ->assertJsonPath('data.session_consumida', false)
            ->assertJsonPath('data.saldo_sesiones', null);

        $membership = $this->membershipOf($customer);
        $this->assertSame(0, $membership->movements()->where('tipo_movimiento', 'debit')->count());
        $this->assertDatabaseHas('attendances', [
            'id' => $response->json('data.attendance_id'),
            'session_consumida' => false,
            'session_movement_id' => null,
        ]);
    }

    public function test_multiple_entries_per_day_are_allowed(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch, 'key-first-entry-1'))
            ->assertCreated();
        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch, 'key-second-entry-2'))
            ->assertCreated();

        $this->assertSame(2, Attendance::where('customer_id', $customer->id)->count());
        $this->assertSame(8, app(MembershipSessionService::class)
            ->balance($this->membershipOf($customer)->id));
    }

    // ── Idempotencia ───────────────────────────────────────

    public function test_repeated_idempotency_key_replays_the_original_result(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('recepcionista', $branch);

        $payload = $this->payload($customer, $branch, 'stable-key-00042');

        $first = $this->postJson('/api/v1/attendances/check-in', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/attendances/check-in', $payload)
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('message', 'Ingreso ya registrado.');

        $this->assertSame($first->json('data.attendance_id'), $second->json('data.attendance_id'));
        $this->assertSame(1, Attendance::where('customer_id', $customer->id)->count());

        // The replay must not debit a second time.
        $this->assertSame(9, app(MembershipSessionService::class)
            ->balance($this->membershipOf($customer)->id));
    }

    public function test_idempotency_key_reused_for_another_operation_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customerA = $this->customerWithSessionMembership($branch, 10);
        $customerB = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('recepcionista', $branch);

        $key = 'shared-key-00000001';
        $this->postJson('/api/v1/attendances/check-in', $this->payload($customerA, $branch, $key))
            ->assertCreated();

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customerB, $branch, $key))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(1, Attendance::count());
        $this->assertSame(10, app(MembershipSessionService::class)
            ->balance($this->membershipOf($customerB)->id));
    }

    public function test_check_in_requires_idempotency_key(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', [
            'ci' => $customer->ci,
            'branch_id' => $branch->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
    }

    // ── Reglas de negocio ──────────────────────────────────

    public function test_unknown_customer_ci_returns_404(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', [
            'ci' => '999999',
            'branch_id' => $branch->id,
            'idempotency_key' => 'missing-customer-key1',
        ])->assertNotFound()->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_check_in_requires_a_valid_ci(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch);
        $this->actingAsRole('recepcionista', $branch);

        $payload = $this->payload($customer, $branch);

        unset($payload['ci']);
        $this->postJson('/api/v1/attendances/check-in', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ci']);

        $payload['ci'] = 'abc123';
        $this->postJson('/api/v1/attendances/check-in', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ci']);

        $payload['ci'] = '123456789012';
        $this->postJson('/api/v1/attendances/check-in', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ci']);

        $this->assertSame(0, Attendance::count());
    }

    public function test_inactive_customer_cannot_check_in(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch);
        $customer->update(['estado' => Customer::STATUS_INACTIVE]);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_customer_without_valid_membership_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_membership_of_another_branch_is_rejected(): void
    {
        $home = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($home, 10);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $other))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_session_membership_without_balance_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'total_sesiones_snapshot' => 10,
            'fecha_inicio' => now('America/La_Paz')->subDays(5)->toDateString(),
        ]);

        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_expired_membership_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->membershipOf($customer)->update([
            'fecha_fin' => now('America/La_Paz')->subDays(2)->toDateString(),
        ]);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_selection_picks_the_membership_ending_soonest(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $later = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'fecha_inicio' => now('America/La_Paz')->subDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(40)->toDateString(),
        ]);
        $sooner = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'fecha_inicio' => now('America/La_Paz')->subDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(5)->toDateString(),
        ]);

        app(MembershipSessionService::class)->credit($later, 5, 'Saldo', $later->created_by);
        app(MembershipSessionService::class)->credit($sooner, 7, 'Saldo', $sooner->created_by);

        $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertCreated();

        $this->assertSame($sooner->id, $response->json('data.membership.id'));
        $this->assertSame(6, $response->json('data.saldo_sesiones'));
    }

    public function test_selection_falls_back_to_another_valid_membership(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $empty = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'fecha_inicio' => now('America/La_Paz')->subDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(5)->toDateString(),
        ]);
        $withBalance = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'fecha_inicio' => now('America/La_Paz')->subDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(40)->toDateString(),
        ]);

        app(MembershipSessionService::class)->credit($withBalance, 3, 'Saldo', $withBalance->created_by);

        $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertCreated();

        $this->assertNotSame($empty->id, $response->json('data.membership.id'));
        $this->assertSame($withBalance->id, $response->json('data.membership.id'));
    }

    public function test_sunday_exception_allows_cross_branch_only_on_sundays(): void
    {
        $home = Branch::factory()->create();
        $other = Branch::factory()->create();

        $customer = Customer::factory()->create(['registro_branch_id' => $home->id]);
        $membership = Membership::factory()->withSundayAccess()->create([
            'customer_id' => $customer->id,
            'branch_id' => $home->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'fecha_inicio' => now('America/La_Paz')->subDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(30)->toDateString(),
        ]);
        app(MembershipSessionService::class)->credit($membership, 5, 'Saldo', $membership->created_by);

        $this->actingAsRole('super-admin');

        // Tuesday: cross-branch is denied even with the Sunday exception flag.
        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $other, 'sunday-key-tuesday1'))
            ->assertStatus(409);

        // Next Sunday the exception applies.
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00', 'America/La_Paz'));

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $other, 'sunday-key-sunday01'))
            ->assertCreated();

        $this->assertSame(1, Attendance::count());
    }

    // ── Autorización ───────────────────────────────────────

    public function test_recepcionista_cannot_check_in_at_another_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($own, 10);
        $this->actingAsRole('recepcionista', $own);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $other))
            ->assertForbidden()
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_inactive_branch_cannot_register_entries(): void
    {
        $branch = Branch::factory()->inactive()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);
    }

    public function test_entrenador_cannot_check_in(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('entrenador', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
    }

    public function test_auditor_cannot_check_in(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('auditor', $branch);

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
    }

    // ── Concurrencia (simulación en SQLite) ────────────────

    public function test_failed_session_debit_rolls_back_the_attendance(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('recepcionista', $branch);

        // Simulates the ledger failing mid-transaction (e.g. a concurrent
        // debit emptied the balance between selection and debit): the
        // attendance insert must be rolled back with it.
        $fired = false;
        MembershipSessionMovement::creating(function () use (&$fired) {
            if (! $fired) {
                $fired = true;
                throw new MembershipException('Saldo de sesiones insuficiente.', 409);
            }
        });

        $this->postJson('/api/v1/attendances/check-in', $this->payload($customer, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false)
            ->assertJsonPath('message', 'Saldo de sesiones insuficiente.');

        $this->assertSame(0, Attendance::count());
        $this->assertSame(10, app(MembershipSessionService::class)
            ->balance($this->membershipOf($customer)->id));
    }
}
