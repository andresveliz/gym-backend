<?php

namespace Tests\Feature\Attendance;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Payments\Models\Payment;
use App\Domains\Settings\Models\Setting;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GuestAttendanceTest extends TestCase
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

    private function payload(Branch $branch, string $key = 'guest-key-000001'): array
    {
        return [
            'branch_id' => $branch->id,
            'idempotency_key' => $key,
            'metodo' => Payment::METODO_EFECTIVO,
        ];
    }

    private function placeholder(): ?Customer
    {
        return Customer::withTrashed()->where('ci', 'invitado')->first();
    }

    // ── Flujo feliz ────────────────────────────────────────

    public function test_guest_session_registers_attendance_and_charges_default_price(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.attendance.tipo_asistencia', Attendance::TIPO_INVITADO)
            ->assertJsonPath('data.attendance.membership.id', null)
            ->assertJsonPath('data.payment.importe', 15)
            ->assertJsonPath('data.payment.metodo_pago', Payment::METODO_EFECTIVO)
            ->assertJsonPath('data.payment.membership_id', null);

        $attendanceId = $response->json('data.attendance.attendance_id');
        $paymentId = $response->json('data.payment.id');

        $this->assertDatabaseHas('attendances', [
            'id' => $attendanceId,
            'membership_id' => null,
            'branch_id' => $branch->id,
            'tipo_asistencia' => Attendance::TIPO_INVITADO,
            'session_consumida' => false,
            'registrado_por' => $user->id,
        ]);

        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'membership_id' => null,
            'attendance_id' => $attendanceId,
            'branch_id' => $branch->id,
            'importe' => 15,
            'recibido_por' => $user->id,
        ]);

        $placeholder = $this->placeholder();
        $this->assertNotNull($placeholder);
        $this->assertSame($placeholder->id, Attendance::find($attendanceId)->customer_id);
        $this->assertSame('Cliente', $placeholder->nombres);
        $this->assertSame('Sesión', $placeholder->apellidos);
    }

    public function test_repeated_key_replays_without_double_charge(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch, 'guest-replay-01'))
            ->assertCreated();

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch, 'guest-replay-01'))
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.payment.importe', 15);

        $this->assertSame(1, Attendance::count());
        $this->assertSame(1, Payment::count());
    }

    public function test_placeholder_customer_is_shared_across_guests(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $first = $this->postJson('/api/v1/attendances/guest', $this->payload($branch, 'guest-share-0001'))
            ->assertCreated();

        $second = $this->postJson('/api/v1/attendances/guest', $this->payload($branch, 'guest-share-0002'))
            ->assertCreated();

        $this->assertSame(
            $first->json('data.attendance.customer.id'),
            $second->json('data.attendance.customer.id'),
        );
        $this->assertSame(1, Customer::where('ci', 'invitado')->count());
    }

    public function test_updated_setting_price_applies_to_next_guest(): void
    {
        $branch = Branch::factory()->create();

        $this->actingAsRole('super-admin');
        $this->putJson('/api/v1/settings/guest_session_price', ['value' => 25])
            ->assertOk();

        $receptionist = User::factory()->create();
        $receptionist->assignRole('recepcionista');
        $receptionist->branches()->attach($branch->id, ['is_default' => true]);
        Sanctum::actingAs($receptionist);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertCreated()
            ->assertJsonPath('data.payment.importe', 25);
    }

    // ── Autorización y validación ──────────────────────────

    public function test_guest_session_denied_for_user_without_branch_access(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertForbidden();

        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_guest_session_denied_for_entrenador(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('entrenador', $branch);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertForbidden();
    }

    public function test_guest_session_rejects_inactive_branch(): void
    {
        $branch = Branch::factory()->create(['status' => 'inactive']);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
    }

    public function test_guest_session_requires_valid_payment_method(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $payload = $this->payload($branch);
        unset($payload['metodo']);

        $this->postJson('/api/v1/attendances/guest', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['metodo']);

        $invalid = $this->payload($branch, 'guest-bad-metodo-1');
        $invalid['metodo'] = 'bitcoin';

        $this->postJson('/api/v1/attendances/guest', $invalid)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['metodo']);

        $this->assertSame(0, Attendance::count());
    }

    public function test_guest_session_rejects_key_used_by_another_operation(): void
    {
        $branchA = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branchA->id]);

        Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branchA->id,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_TIEMPO,
            'total_sesiones_snapshot' => null,
            'fecha_inicio' => now('America/La_Paz')->subDays(5)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(25)->toDateString(),
        ]);

        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/attendances/check-in', [
            'ci' => $customer->ci,
            'branch_id' => $branchA->id,
            'idempotency_key' => 'shared-key-000001',
        ])->assertCreated();

        $this->postJson('/api/v1/attendances/guest', $this->payload($branchA, 'shared-key-000001'))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(1, Attendance::count());
    }

    // ── Precio no configurado ──────────────────────────────

    public function test_missing_price_fails_without_partial_attendance(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        Setting::query()->where('key', Setting::KEY_GUEST_SESSION_PRICE)->delete();

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertStatus(500)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_zero_price_fails_without_partial_attendance(): void
    {
        $branch = Branch::factory()->create();

        Setting::query()
            ->where('key', Setting::KEY_GUEST_SESSION_PRICE)
            ->update(['value' => '0']);

        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertStatus(500)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, Payment::count());
    }

    // ── Listados y reportes ────────────────────────────────

    public function test_guest_attendance_appears_in_listing_and_summary(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertCreated();

        $this->getJson('/api/v1/attendances?tipo_asistencia=invitado')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data');

        $this->getJson('/api/v1/attendances/summary')
            ->assertOk()
            ->assertJsonPath('data.total_ingresos', 1)
            ->assertJsonPath('data.clientes_unicos', 1)
            ->assertJsonPath('data.por_tipo_membresia.sin_membresia', 1);
    }

    public function test_guest_payment_appears_in_payment_listing(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/attendances/guest', $this->payload($branch))
            ->assertCreated();

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.importe', 15)
            ->assertJsonPath('data.data.0.membership_id', null);
    }
}
