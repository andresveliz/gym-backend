<?php

namespace Tests\Feature\Reports;

use App\Domains\Branches\Models\Branch;
use App\Domains\Products\Models\Product;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpiringProductsReportTest extends TestCase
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

    private function createProduct(Branch $branch, array $overrides = []): Product
    {
        return Product::factory()->create(['branch_id' => $branch->id] + $overrides);
    }

    public function test_lists_products_expiring_within_the_window(): void
    {
        $branch = Branch::factory()->create();
        $hoy = now('America/La_Paz')->toDateString();

        $dueToday = $this->createProduct($branch, [
            'nombre' => 'Vence Hoy',
            'fecha_vencimiento' => $hoy,
        ]);
        $dueInTen = $this->createProduct($branch, [
            'nombre' => 'Vence En Diez',
            'fecha_vencimiento' => now('America/La_Paz')->addDays(10)->toDateString(),
        ]);
        // Outside the default 30-day window.
        $this->createProduct($branch, [
            'nombre' => 'Vence En Treinta Y Uno',
            'fecha_vencimiento' => now('America/La_Paz')->addDays(31)->toDateString(),
        ]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/products-expiring')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.fecha', $hoy)
            ->assertJsonPath('data.dias', 30)
            ->assertJsonPath('data.total_por_vencer', 2)
            ->assertJsonPath('data.total_vencidos', 0);

        $porVencer = $response->json('data.por_vencer');
        $this->assertCount(2, $porVencer);

        // Ordered by fecha_vencimiento ascending: today first.
        $this->assertSame($dueToday->id, $porVencer[0]['id']);
        $this->assertSame($hoy, $porVencer[0]['fecha_vencimiento']);
        $this->assertSame(0, $porVencer[0]['dias_restantes']);
        $this->assertSame($branch->id, $porVencer[0]['branch']['id']);
        $this->assertSame('Vence Hoy', $porVencer[0]['nombre']);
        $this->assertSame(Product::ESTADO_ACTIVO, $porVencer[0]['estado']);

        $this->assertSame($dueInTen->id, $porVencer[1]['id']);
        $this->assertSame(10, $porVencer[1]['dias_restantes']);
        $this->assertArrayNotHasKey('dias_vencida', $porVencer[0]);
    }

    public function test_lists_expired_products(): void
    {
        $branch = Branch::factory()->create();

        $this->createProduct($branch, [
            'nombre' => 'Vencido Viejo',
            'fecha_vencimiento' => now('America/La_Paz')->subDays(5)->toDateString(),
        ]);
        $this->createProduct($branch, [
            'nombre' => 'Vencido Ayer',
            'fecha_vencimiento' => now('America/La_Paz')->subDay()->toDateString(),
        ]);
        // Without fecha_vencimiento: never expires, not reported.
        $this->createProduct($branch, ['nombre' => 'Sin Fecha']);
        // Inactive products are out of the control scope.
        $this->createProduct($branch, [
            'nombre' => 'Inactivo Vencido',
            'estado' => Product::ESTADO_INACTIVO,
            'fecha_vencimiento' => now('America/La_Paz')->subDays(3)->toDateString(),
        ]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/reports/products-expiring')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 0)
            ->assertJsonPath('data.total_vencidos', 2);

        $vencidos = $response->json('data.vencidos');
        $this->assertCount(2, $vencidos);

        // Ordered by fecha_vencimiento descending: most recently
        // expired first (same convention as expiringMemberships).
        $this->assertSame('Vencido Ayer', $vencidos[0]['nombre']);
        $this->assertSame(1, $vencidos[0]['dias_vencida']);
        $this->assertSame('Vencido Viejo', $vencidos[1]['nombre']);
        $this->assertSame(5, $vencidos[1]['dias_vencida']);
        $this->assertArrayNotHasKey('dias_restantes', $vencidos[0]);
    }

    public function test_custom_window_respects_dias(): void
    {
        $branch = Branch::factory()->create();
        $dueInTen = $this->createProduct($branch, [
            'fecha_vencimiento' => now('America/La_Paz')->addDays(10)->toDateString(),
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/products-expiring?dias=7')
            ->assertOk()
            ->assertJsonPath('data.dias', 7)
            ->assertJsonPath('data.total_por_vencer', 0);

        $this->getJson('/api/v1/reports/products-expiring?dias=10')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 1)
            ->assertJsonPath('data.por_vencer.0.id', $dueInTen->id);
    }

    public function test_rejects_out_of_range_dias(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/reports/products-expiring?dias=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dias']);

        $this->getJson('/api/v1/reports/products-expiring?dias=400')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dias']);
    }

    public function test_is_scoped_to_assigned_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->createProduct($own, [
            'fecha_vencimiento' => now('America/La_Paz')->addDays(5)->toDateString(),
        ]);
        $this->createProduct($other, [
            'fecha_vencimiento' => now('America/La_Paz')->addDays(5)->toDateString(),
        ]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/reports/products-expiring')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 1);
    }

    public function test_branch_filter_is_denied_for_inaccessible_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/reports/products-expiring?branch_id={$other->id}")
            ->assertForbidden();
    }

    public function test_entrenador_cannot_view_expiring_report(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/reports/products-expiring')->assertForbidden();
    }

    public function test_auditor_can_view_expiring_report(): void
    {
        $branch = Branch::factory()->create();
        $this->createProduct($branch, [
            'fecha_vencimiento' => now('America/La_Paz')->addDays(3)->toDateString(),
        ]);

        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/reports/products-expiring')
            ->assertOk()
            ->assertJsonPath('data.total_por_vencer', 1);
    }
}
