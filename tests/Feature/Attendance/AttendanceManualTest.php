<?php

namespace Tests\Feature\Attendance;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Services\MembershipSessionService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceManualTest extends TestCase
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

    private function payload(Customer $customer, Branch $branch, array $extra = []): array
    {
        return array_merge([
            'ci' => $customer->ci,
            'branch_id' => $branch->id,
            'motivo' => 'Cliente olvidó su carnet',
        ], $extra);
    }

    private function membershipOf(Customer $customer): Membership
    {
        return Membership::query()
            ->where('customer_id', $customer->id)
            ->orderBy('id')
            ->firstOrFail();
    }

    // ── Registro manual ────────────────────────────────────

    public function test_manual_entry_is_recorded_with_the_reason(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $user = $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch, [
            'notas' => 'Foto de carnet verificada',
        ]))->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.tipo_asistencia', 'manual')
            ->assertJsonPath('data.session_consumida', true)
            ->assertJsonPath('data.saldo_sesiones', 9);

        $attendance = Attendance::findOrFail($response->json('data.attendance_id'));
        $this->assertSame(Attendance::TIPO_MANUAL, $attendance->tipo_asistencia);
        $this->assertSame($user->id, $attendance->registrado_por);
        $this->assertStringContainsString('Cliente olvidó su carnet', $attendance->notas);
        $this->assertStringContainsString('Foto de carnet verificada', $attendance->notas);
    }

    public function test_manual_reason_is_required(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/manual', [
            'ci' => $customer->ci,
            'branch_id' => $branch->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['motivo']);
    }

    public function test_manual_requires_a_valid_ci(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch);
        $this->actingAsRole('recepcionista', $branch);

        $payload = $this->payload($customer, $branch);

        unset($payload['ci']);
        $this->postJson('/api/v1/attendances/manual', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ci']);

        $payload['ci'] = 'no-numerico';
        $this->postJson('/api/v1/attendances/manual', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ci']);
    }

    public function test_manual_without_idempotency_key_allows_repeated_entries(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch))
            ->assertCreated();
        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch))
            ->assertCreated();

        $this->assertSame(2, Attendance::count());
    }

    public function test_manual_idempotency_key_replays_the_original_result(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('recepcionista', $branch);

        $payload = $this->payload($customer, $branch, ['idempotency_key' => 'manual-key-000001']);

        $first = $this->postJson('/api/v1/attendances/manual', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/attendances/manual', $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Ingreso ya registrado.');

        $this->assertSame($first->json('data.attendance_id'), $second->json('data.attendance_id'));
        $this->assertSame(1, Attendance::count());
        $this->assertSame(9, app(MembershipSessionService::class)
            ->balance($this->membershipOf($customer)->id));
    }

    // ── Membresía explícita ────────────────────────────────

    public function test_explicit_membership_id_restricts_the_selection(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);

        $time = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_TIEMPO,
            'total_sesiones_snapshot' => null,
            'fecha_inicio' => now('America/La_Paz')->subDays(5)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(25)->toDateString(),
        ]);

        $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch, [
            'membership_id' => $time->id,
        ]))->assertCreated();

        $this->assertSame($time->id, $response->json('data.membership.id'));
        $this->assertFalse($response->json('data.session_consumida'));

        // The session membership was left untouched: no fallback selection.
        $this->assertSame(10, app(MembershipSessionService::class)
            ->balance($this->membershipOf($customer)->id));
    }

    public function test_explicit_membership_of_another_customer_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $foreign = $this->customerWithSessionMembership($branch, 10);

        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch, [
            'membership_id' => $this->membershipOf($foreign)->id,
        ]))->assertStatus(409)->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    // ── Autorización ───────────────────────────────────────

    public function test_recepcionista_cannot_register_manual_entries_at_another_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($own, 10);
        $this->actingAsRole('recepcionista', $own);

        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $other))
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
    }

    public function test_entrenador_cannot_register_manual_entries(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('entrenador', $branch);

        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch))
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
    }

    public function test_auditor_cannot_register_manual_entries(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('auditor', $branch);

        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch))
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
    }

    public function test_admin_sucursal_can_register_manual_entries(): void
    {
        $branch = Branch::factory()->create();
        $customer = $this->customerWithSessionMembership($branch, 10);
        $this->actingAsRole('admin-sucursal', $branch);

        $this->postJson('/api/v1/attendances/manual', $this->payload($customer, $branch))
            ->assertCreated()
            ->assertJsonPath('data.tipo_asistencia', 'manual');
    }
}
