<?php

namespace Tests\Feature\Reports;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NewCustomersReportTest extends TestCase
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

    public function test_reports_new_customers_in_range_with_breakdowns(): void
    {
        $branchX = Branch::factory()->create();
        $branchY = Branch::factory()->create();

        Customer::factory()->create(['registro_branch_id' => $branchX->id]);
        Customer::factory()->create(['registro_branch_id' => $branchX->id]);
        Customer::factory()->create(['registro_branch_id' => $branchY->id]);

        $today = now('America/La_Paz')->toDateString();
        $this->actingAsRole('super-admin');

        $response = $this->getJson("/api/v1/reports/new-customers?fecha_inicio={$today}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha_inicio', $today)
            ->assertJsonPath('data.fecha_fin', $today)
            ->assertJsonPath('data.total', 3);

        $porDia = collect($response->json('data.por_dia'));
        $this->assertCount(1, $porDia);
        $this->assertSame($today, $porDia->first()['fecha']);
        $this->assertSame(3, $porDia->first()['total']);

        $porSucursal = collect($response->json('data.por_sucursal'));
        $this->assertSame(2, $porSucursal->firstWhere('branch_id', $branchX->id)['total']);
        $this->assertSame($branchX->name, $porSucursal->firstWhere('branch_id', $branchX->id)['name']);
        $this->assertSame(1, $porSucursal->firstWhere('branch_id', $branchY->id)['total']);
    }

    public function test_counts_customer_created_late_in_previous_day(): void
    {
        $branch = Branch::factory()->create();
        $yesterday = now('America/La_Paz')->subDay()->toDateString();

        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        // 23:00 yesterday in America/La_Paz is already "today" in UTC;
        // it must still count as yesterday for the report.
        $lateYesterday = now('America/La_Paz')->subDay()->setTime(23, 0);
        $customer->forceFill(['created_at' => $lateYesterday->copy()->utc()])->save();

        $this->actingAsRole('super-admin');

        $yesterdayResponse = $this->getJson("/api/v1/reports/new-customers?fecha_inicio={$yesterday}&fecha_fin={$yesterday}")
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $porDia = collect($yesterdayResponse->json('data.por_dia'));
        $this->assertSame(1, $porDia->firstWhere('fecha', $yesterday)['total']);

        $today = now('America/La_Paz')->toDateString();
        $this->getJson("/api/v1/reports/new-customers?fecha_inicio={$today}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    public function test_defaults_to_current_month(): void
    {
        $branch = Branch::factory()->create();
        Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/new-customers')
            ->assertOk()
            ->assertJsonPath('data.fecha_inicio', now('America/La_Paz')->startOfMonth()->toDateString())
            ->assertJsonPath('data.fecha_fin', now('America/La_Paz')->toDateString())
            ->assertJsonPath('data.total', 1);
    }

    public function test_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        Customer::factory()->create(['registro_branch_id' => $own->id]);
        Customer::factory()->create(['registro_branch_id' => $other->id]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/new-customers')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/reports/new-customers?branch_id={$other->id}")->assertForbidden();
    }

    public function test_rejects_inverted_date_range(): void
    {
        $this->actingAsRole('super-admin');

        $tomorrow = now('America/La_Paz')->addDay()->toDateString();
        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/new-customers?fecha_inicio={$tomorrow}&fecha_fin={$today}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_entrenador_cannot_view_new_customers_report(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/new-customers')->assertForbidden();
    }

    public function test_auditor_can_view_new_customers_report(): void
    {
        $branch = Branch::factory()->create();
        Customer::factory()->create(['registro_branch_id' => $branch->id]);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/new-customers')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }
}
