<?php

namespace Tests\Feature\Reports;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncomeReportTest extends TestCase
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

    private function createPayment(Branch $branch, array $overrides = []): Payment
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $membership = Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
        ]);

        return Payment::factory()->create([
            'membership_id' => $membership->id,
            'branch_id' => $branch->id,
        ] + $overrides);
    }

    public function test_incomes_reports_totals_and_breakdowns(): void
    {
        $branchX = Branch::factory()->create();
        $branchY = Branch::factory()->create();

        $this->createPayment($branchX, ['importe' => 100, 'fecha_pago' => now('America/La_Paz')]);
        $this->createPayment($branchX, [
            'importe' => 250,
            'metodo_pago' => Payment::METODO_TRANSFERENCIA,
            'fecha_pago' => now('America/La_Paz'),
        ]);
        $this->createPayment($branchY, ['importe' => 50, 'fecha_pago' => now('America/La_Paz')]);

        $today = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $response = $this->getJson("/api/v1/reports/incomes?fecha_inicio={$today}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha_inicio', $today)
            ->assertJsonPath('data.fecha_fin', $today)
            ->assertJsonPath('data.total_pagos', 3);

        $this->assertEquals(400, $response->json('data.total_importe'));

        $porMetodo = collect($response->json('data.por_metodo'));
        $this->assertSame(2, $porMetodo->firstWhere('metodo', 'efectivo')['cantidad']);
        $this->assertEquals(150, $porMetodo->firstWhere('metodo', 'efectivo')['total']);
        $this->assertSame(1, $porMetodo->firstWhere('metodo', 'transferencia')['cantidad']);
        $this->assertEquals(250, $porMetodo->firstWhere('metodo', 'transferencia')['total']);

        $porSucursal = collect($response->json('data.por_sucursal'));
        $this->assertSame(2, $porSucursal->firstWhere('branch_id', $branchX->id)['cantidad']);
        $this->assertEquals(350, $porSucursal->firstWhere('branch_id', $branchX->id)['total']);
        $this->assertSame($branchX->name, $porSucursal->firstWhere('branch_id', $branchX->id)['name']);
        $this->assertSame(1, $porSucursal->firstWhere('branch_id', $branchY->id)['cantidad']);

        $porDia = collect($response->json('data.por_dia'));
        $this->assertCount(1, $porDia);
        $this->assertSame($today, $porDia->first()['fecha']);
        $this->assertSame(3, $porDia->first()['cantidad']);
        $this->assertEquals(400, $porDia->first()['total']);
    }

    public function test_incomes_excludes_payments_outside_range(): void
    {
        $branch = Branch::factory()->create();
        $this->createPayment($branch, ['importe' => 100, 'fecha_pago' => now('America/La_Paz')]);
        $this->createPayment($branch, ['importe' => 999, 'fecha_pago' => now('America/La_Paz')->subDay()]);

        $today = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $response = $this->getJson("/api/v1/reports/incomes?fecha_inicio={$today}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('data.total_pagos', 1);

        $this->assertEquals(100, $response->json('data.total_importe'));
    }

    public function test_incomes_defaults_to_current_month(): void
    {
        $branch = Branch::factory()->create();
        $this->createPayment($branch, ['importe' => 75, 'fecha_pago' => now('America/La_Paz')]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/incomes')
            ->assertOk()
            ->assertJsonPath('data.fecha_inicio', now('America/La_Paz')->startOfMonth()->toDateString())
            ->assertJsonPath('data.fecha_fin', now('America/La_Paz')->toDateString())
            ->assertJsonPath('data.total_pagos', 1);

        $this->assertEquals(75, $response->json('data.total_importe'));
    }

    public function test_incomes_filters_by_payment_method(): void
    {
        $branch = Branch::factory()->create();
        $this->createPayment($branch, ['importe' => 100, 'fecha_pago' => now('America/La_Paz')]);
        $this->createPayment($branch, [
            'importe' => 250,
            'metodo_pago' => Payment::METODO_TRANSFERENCIA,
            'fecha_pago' => now('America/La_Paz'),
        ]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/incomes?metodo_pago=efectivo')
            ->assertOk()
            ->assertJsonPath('data.total_pagos', 1);

        $this->assertEquals(100, $response->json('data.total_importe'));
    }

    public function test_incomes_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->createPayment($own, ['importe' => 100, 'fecha_pago' => now('America/La_Paz')]);
        $this->createPayment($other, ['importe' => 500, 'fecha_pago' => now('America/La_Paz')]);

        $this->actingAsRole('admin-sucursal', $own);

        $response = $this->getJson('/api/v1/reports/incomes')
            ->assertOk()
            ->assertJsonPath('data.total_pagos', 1);

        $this->assertEquals(100, $response->json('data.total_importe'));
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/reports/incomes?branch_id={$other->id}")->assertForbidden();
    }

    public function test_rejects_inverted_date_range(): void
    {
        $this->actingAsRole('super-admin');

        $tomorrow = now('America/La_Paz')->addDay()->toDateString();
        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/incomes?fecha_inicio={$tomorrow}&fecha_fin={$today}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_rejects_incomplete_date_range(): void
    {
        $this->actingAsRole('super-admin');

        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/incomes?fecha_inicio={$today}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_rejects_invalid_payment_method(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/incomes?metodo_pago=bitcoin')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['metodo_pago']);
    }

    public function test_entrenador_cannot_view_income_report(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/incomes')->assertForbidden();
    }

    public function test_auditor_can_view_income_report(): void
    {
        $branch = Branch::factory()->create();
        $this->createPayment($branch, ['importe' => 100, 'fecha_pago' => now('America/La_Paz')]);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/incomes')
            ->assertOk()
            ->assertJsonPath('data.total_pagos', 1);
    }
}
