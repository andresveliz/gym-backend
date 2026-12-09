<?php

namespace Tests\Feature\Reports;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Payments\Models\Payment;
use App\Domains\Products\Models\Sale;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StaffCashCloseReportTest extends TestCase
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

    private function createMembershipPayment(Branch $branch, User $staff, array $overrides = []): Payment
    {
        return Payment::factory()->create([
            'branch_id' => $branch->id,
            'recibido_por' => $staff,
        ] + $overrides);
    }

    private function createSale(Branch $branch, User $seller, array $overrides = []): Sale
    {
        return Sale::factory()->create([
            'branch_id' => $branch->id,
            'vendido_por' => $seller,
        ] + $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function voidedSaleState(): array
    {
        return [
            'estado' => Sale::ESTADO_ANULADA,
            'motivo_anulacion' => 'Anulación de prueba',
            'fecha_anulacion' => now('America/La_Paz'),
        ];
    }

    public function test_cash_close_groups_payments_and_sales_by_staff(): void
    {
        $branch = Branch::factory()->create();
        $alice = User::factory()->create(['name' => 'Alice']);
        $bob = User::factory()->create(['name' => 'Bob']);

        // Alice: two cobros (membresia en efectivo + venta por transferencia).
        $this->createMembershipPayment($branch, $alice, ['importe' => 100]);
        $sale = $this->createSale($branch, $bob, ['total' => 250]);
        Payment::factory()->create([
            'membership_id' => null,
            'sale_id' => $sale->id,
            'branch_id' => $branch->id,
            'recibido_por' => $alice,
            'importe' => 250,
            'metodo_pago' => Payment::METODO_TRANSFERENCIA,
        ]);

        // Bob: one cobro (invitado) + one active sale + one voided sale.
        $attendance = Attendance::factory()->create(['branch_id' => $branch->id]);
        Payment::factory()->create([
            'membership_id' => null,
            'attendance_id' => $attendance->id,
            'branch_id' => $branch->id,
            'recibido_por' => $bob,
            'importe' => 50,
        ]);
        $this->createSale($branch, $bob, ['total' => 80] + $this->voidedSaleState());

        $today = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/staff-cash-close')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha_inicio', $today)
            ->assertJsonPath('data.fecha_fin', $today)
            ->assertJsonPath('data.resumen.total_pagos', 3)
            ->assertJsonPath('data.resumen.total_cobros', 400)
            ->assertJsonPath('data.resumen.cantidad_ventas_activas', 1)
            ->assertJsonPath('data.resumen.total_ventas_activas', 250)
            ->assertJsonPath('data.resumen.cantidad_ventas_anuladas', 1)
            ->assertJsonPath('data.resumen.total_ventas_anuladas', 80);

        $porPersonal = $response->json('data.por_personal');
        $this->assertCount(2, $porPersonal);

        // Ordenado por nombre: Alice antes que Bob.
        $this->assertSame('Alice', $porPersonal[0]['name']);
        $this->assertSame($alice->id, $porPersonal[0]['user_id']);
        $this->assertSame($alice->email, $porPersonal[0]['email']);

        $aliceRow = $porPersonal[0];
        $this->assertSame(2, $aliceRow['cobros']['cantidad']);
        $this->assertEquals(350, $aliceRow['cobros']['total']);
        $this->assertSame(0, $aliceRow['ventas']['cantidad']);
        $this->assertEquals(0, $aliceRow['ventas']['total']);

        $porMetodo = collect($aliceRow['cobros']['por_metodo']);
        $this->assertSame(1, $porMetodo->firstWhere('metodo', 'efectivo')['cantidad']);
        $this->assertEquals(100, $porMetodo->firstWhere('metodo', 'efectivo')['total']);
        $this->assertSame(1, $porMetodo->firstWhere('metodo', 'transferencia')['cantidad']);
        $this->assertEquals(250, $porMetodo->firstWhere('metodo', 'transferencia')['total']);

        $porOrigen = collect($aliceRow['cobros']['por_origen']);
        $this->assertSame(1, $porOrigen->firstWhere('origen', 'membresia')['cantidad']);
        $this->assertEquals(100, $porOrigen->firstWhere('origen', 'membresia')['total']);
        $this->assertSame(1, $porOrigen->firstWhere('origen', 'venta')['cantidad']);
        $this->assertEquals(250, $porOrigen->firstWhere('origen', 'venta')['total']);

        $bobRow = $porPersonal[1];
        $this->assertSame('Bob', $bobRow['name']);
        $this->assertSame($bob->id, $bobRow['user_id']);
        $this->assertSame(1, $bobRow['cobros']['cantidad']);
        $this->assertEquals(50, $bobRow['cobros']['total']);
        $this->assertSame('invitado', $bobRow['cobros']['por_origen'][0]['origen']);
        $this->assertSame(1, $bobRow['ventas']['cantidad']);
        $this->assertEquals(250, $bobRow['ventas']['total']);
        $this->assertSame(1, $bobRow['ventas']['cantidad_anuladas']);
        $this->assertEquals(80, $bobRow['ventas']['total_anuladas']);
    }

    public function test_cash_close_excludes_payments_of_voided_sales(): void
    {
        $branch = Branch::factory()->create();
        $staff = User::factory()->create();

        $voidedSale = $this->createSale($branch, $staff, ['total' => 80] + $this->voidedSaleState());

        Payment::factory()->create([
            'membership_id' => null,
            'sale_id' => $voidedSale->id,
            'branch_id' => $branch->id,
            'recibido_por' => $staff,
            'importe' => 80,
        ]);
        $this->createMembershipPayment($branch, $staff, ['importe' => 30]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/staff-cash-close')
            ->assertOk()
            ->assertJsonPath('data.resumen.total_pagos', 1)
            ->assertJsonPath('data.resumen.total_cobros', 30)
            ->assertJsonPath('data.resumen.cantidad_ventas_anuladas', 1);

        $row = $response->json('data.por_personal')[0];
        $this->assertSame(1, $row['cobros']['cantidad']);
        $this->assertEquals(30, $row['cobros']['total']);
        $this->assertSame(1, $row['ventas']['cantidad_anuladas']);
        $this->assertEquals(80, $row['ventas']['total_anuladas']);
    }

    public function test_cash_close_defaults_to_today(): void
    {
        $branch = Branch::factory()->create();
        $staff = User::factory()->create();
        $this->createMembershipPayment($branch, $staff, ['importe' => 100, 'fecha_pago' => now('America/La_Paz')]);
        $this->createMembershipPayment($branch, $staff, ['importe' => 999, 'fecha_pago' => now('America/La_Paz')->subDay()]);

        $today = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/staff-cash-close')
            ->assertOk()
            ->assertJsonPath('data.fecha_inicio', $today)
            ->assertJsonPath('data.fecha_fin', $today)
            ->assertJsonPath('data.resumen.total_pagos', 1)
            ->assertJsonPath('data.resumen.total_cobros', 100);
    }

    public function test_cash_close_respects_custom_range(): void
    {
        $branch = Branch::factory()->create();
        $staff = User::factory()->create();
        $this->createMembershipPayment($branch, $staff, ['importe' => 200, 'fecha_pago' => now('America/La_Paz')->subDays(2)]);

        $from = now('America/La_Paz')->subDays(3)->toDateString();
        $to = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/reports/staff-cash-close?fecha_inicio={$from}&fecha_fin={$to}")
            ->assertOk()
            ->assertJsonPath('data.fecha_inicio', $from)
            ->assertJsonPath('data.fecha_fin', $to)
            ->assertJsonPath('data.resumen.total_pagos', 1)
            ->assertJsonPath('data.resumen.total_cobros', 200);
    }

    public function test_cash_close_filters_by_staff_member(): void
    {
        $branch = Branch::factory()->create();
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $this->createMembershipPayment($branch, $alice, ['importe' => 100]);
        $this->createMembershipPayment($branch, $bob, ['importe' => 500]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson("/api/v1/reports/staff-cash-close?user_id={$alice->id}")
            ->assertOk()
            ->assertJsonPath('data.resumen.total_pagos', 1)
            ->assertJsonPath('data.resumen.total_cobros', 100);

        $porPersonal = $response->json('data.por_personal');
        $this->assertCount(1, $porPersonal);
        $this->assertSame($alice->id, $porPersonal[0]['user_id']);
    }

    public function test_cash_close_returns_empty_list_without_movements(): void
    {
        Branch::factory()->create();
        User::factory()->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/staff-cash-close')
            ->assertOk()
            ->assertJsonPath('data.resumen.total_pagos', 0)
            ->assertJsonPath('data.resumen.total_cobros', 0)
            ->assertJsonPath('data.por_personal', []);
    }

    public function test_cash_close_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $staff = User::factory()->create();
        $this->createMembershipPayment($own, $staff, ['importe' => 100]);
        $this->createMembershipPayment($other, $staff, ['importe' => 500]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/staff-cash-close')
            ->assertOk()
            ->assertJsonPath('data.resumen.total_pagos', 1)
            ->assertJsonPath('data.resumen.total_cobros', 100);
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/reports/staff-cash-close?branch_id={$other->id}")->assertForbidden();
    }

    public function test_rejects_inverted_date_range(): void
    {
        $this->actingAsRole('super-admin');

        $tomorrow = now('America/La_Paz')->addDay()->toDateString();
        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/staff-cash-close?fecha_inicio={$tomorrow}&fecha_fin={$today}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_rejects_incomplete_date_range(): void
    {
        $this->actingAsRole('super-admin');

        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/staff-cash-close?fecha_inicio={$today}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_rejects_unknown_staff_member(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/staff-cash-close?user_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
    }

    public function test_entrenador_cannot_view_cash_close_report(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/staff-cash-close')->assertForbidden();
    }

    public function test_auditor_can_view_cash_close_report(): void
    {
        $branch = Branch::factory()->create();
        $staff = User::factory()->create();
        $this->createMembershipPayment($branch, $staff, ['importe' => 100]);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/staff-cash-close')
            ->assertOk()
            ->assertJsonPath('data.resumen.total_pagos', 1)
            ->assertJsonPath('data.resumen.total_cobros', 100);
    }
}
