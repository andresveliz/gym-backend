<?php

namespace Tests\Feature\Products;

use App\Domains\Branches\Models\Branch;
use App\Domains\Products\Models\Product;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductCrudTest extends TestCase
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

    private function payload(Branch $branch, array $overrides = []): array
    {
        return array_merge([
            'branch_id' => $branch->id,
            'nombre' => 'Proteína Whey',
            'codigo' => 'PRD-0001',
            'precio' => 150,
            'stock' => 20,
        ], $overrides);
    }

    // ── Flujo feliz ────────────────────────────────────────

    public function test_creates_product_for_branch(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/products', $this->payload($branch))
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.nombre', 'Proteína Whey')
            ->assertJsonPath('data.precio', 150)
            ->assertJsonPath('data.stock', 20)
            ->assertJsonPath('data.estado', Product::ESTADO_ACTIVO)
            ->assertJsonPath('data.branch_id', $branch->id);

        $this->assertDatabaseHas('products', [
            'id' => $response->json('data.id'),
            'branch_id' => $branch->id,
            'nombre' => 'Proteína Whey',
            'codigo' => 'PRD-0001',
            'estado' => Product::ESTADO_ACTIVO,
        ]);
    }

    public function test_product_requires_branch_access(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->postJson('/api/v1/products', $this->payload($branch))
            ->assertForbidden();

        $this->assertSame(0, Product::count());
    }

    public function test_creates_product_without_codigo(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $payload = $this->payload($branch);
        unset($payload['codigo']);

        $this->postJson('/api/v1/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.codigo', null);
    }

    // ── Validación ─────────────────────────────────────────

    public function test_rejects_zero_price(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/products', $this->payload($branch, ['precio' => 0]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['precio']);

        $this->assertSame(0, Product::count());
    }

    public function test_rejects_negative_stock(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/products', $this->payload($branch, ['stock' => -1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stock']);
    }

    public function test_rejects_missing_branch(): void
    {
        $this->actingAsRole('super-admin');

        $payload = $this->payload(Branch::factory()->create());
        unset($payload['branch_id']);

        $this->postJson('/api/v1/products', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['branch_id']);
    }

    // ── Código único por sucursal ──────────────────────────

    public function test_rejects_duplicate_codigo_in_same_branch(): void
    {
        $branch = Branch::factory()->create();
        Product::factory()->create(['branch_id' => $branch->id, 'codigo' => 'PRD-0001']);

        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/products', $this->payload($branch))
            ->assertStatus(422)
            ->assertJsonPath('res', false);

        $this->assertSame(1, Product::count());
    }

    public function test_allows_same_codigo_in_different_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        Product::factory()->create(['branch_id' => $branchA->id, 'codigo' => 'PRD-0001']);

        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/products', $this->payload($branchB))
            ->assertCreated();

        $this->assertSame(2, Product::count());
    }

    // ── Listado ────────────────────────────────────────────

    public function test_listing_is_scoped_to_user_branches(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        Product::factory()->create(['branch_id' => $branchA->id, 'nombre' => 'Producto A']);
        Product::factory()->create(['branch_id' => $branchB->id, 'nombre' => 'Producto B']);

        $this->actingAsRole('recepcionista', $branchA);

        $response = $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'Producto A');
    }

    public function test_super_admin_sees_products_of_every_branch(): void
    {
        Product::factory()->count(2)->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');
    }

    public function test_listing_defaults_to_active_and_searches_by_name(): void
    {
        $branch = Branch::factory()->create();
        Product::factory()->create(['branch_id' => $branch->id, 'nombre' => 'Barra de Chocolate']);
        Product::factory()->inactive()->create(['branch_id' => $branch->id, 'nombre' => 'Barra Vieja']);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'Barra de Chocolate');

        $this->getJson('/api/v1/products?search=Barra&estado=inactivo')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'Barra Vieja');
    }

    // ── Detalle ────────────────────────────────────────────

    public function test_show_returns_product_detail(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('recepcionista', $branch);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $product->id);
    }

    public function test_show_returns_404_for_missing_product(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/products/999999')
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_show_denied_for_user_without_branch_access(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('recepcionista');

        $this->getJson("/api/v1/products/{$product->id}")->assertForbidden();
    }

    // ── Actualización ──────────────────────────────────────

    public function test_updates_price_stock_and_codigo(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create([
            'branch_id' => $branch->id,
            'precio' => 100,
            'stock' => 5,
        ]);

        $this->actingAsRole('recepcionista', $branch);

        $this->putJson("/api/v1/products/{$product->id}", [
            'precio' => 120,
            'stock' => 30,
            'codigo' => 'PRD-NEW',
        ])->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.precio', 120)
            ->assertJsonPath('data.stock', 30)
            ->assertJsonPath('data.codigo', 'PRD-NEW');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'precio' => 120,
            'stock' => 30,
            'codigo' => 'PRD-NEW',
        ]);
    }

    public function test_update_cannot_move_product_to_another_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branchA->id]);

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/products/{$product->id}", [
            'branch_id' => $branchB->id,
            'nombre' => 'Renombrado',
        ])->assertOk();

        $this->assertSame($branchA->id, $product->fresh()->branch_id);
    }

    public function test_update_rejects_codigo_taken_by_another_product(): void
    {
        $branch = Branch::factory()->create();
        Product::factory()->create(['branch_id' => $branch->id, 'codigo' => 'PRD-TAKEN']);
        $product = Product::factory()->create(['branch_id' => $branch->id, 'codigo' => 'PRD-OWN']);

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/products/{$product->id}", ['codigo' => 'PRD-TAKEN'])
            ->assertStatus(422)
            ->assertJsonPath('res', false);
    }

    public function test_update_allows_reusing_its_own_codigo(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id, 'codigo' => 'PRD-OWN']);

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/products/{$product->id}", [
            'codigo' => 'PRD-OWN',
            'precio' => 99,
        ])->assertOk();
    }

    // ── Vencimiento ───────────────────────────────────────

    public function test_creates_product_with_fecha_vencimiento(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        // Past dates are allowed: stock received already expired.
        $pasada = now('America/La_Paz')->subDays(3)->toDateString();

        $this->postJson('/api/v1/products', $this->payload($branch, ['fecha_vencimiento' => $pasada]))
            ->assertCreated()
            ->assertJsonPath('data.fecha_vencimiento', $pasada)
            ->assertJsonPath('data.estado_vencimiento', Product::VENCIMIENTO_VENCIDO);

        $this->postJson('/api/v1/products', $this->payload($branch, [
            'codigo' => 'PRD-0002',
            'fecha_vencimiento' => null,
        ]))->assertCreated()
            ->assertJsonPath('data.fecha_vencimiento', null)
            ->assertJsonPath('data.estado_vencimiento', Product::VENCIMIENTO_SIN_FECHA);
    }

    public function test_rejects_invalid_fecha_vencimiento(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/products', $this->payload($branch, ['fecha_vencimiento' => 'no-es-fecha']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_vencimiento']);
    }

    public function test_update_sets_and_clears_fecha_vencimiento(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('recepcionista', $branch);

        $futura = now('America/La_Paz')->addDays(10)->toDateString();

        $this->putJson("/api/v1/products/{$product->id}", ['fecha_vencimiento' => $futura])
            ->assertOk()
            ->assertJsonPath('data.fecha_vencimiento', $futura)
            ->assertJsonPath('data.estado_vencimiento', Product::VENCIMIENTO_POR_VENCER);

        $this->assertSame($futura, $product->fresh()->fecha_vencimiento?->toDateString());

        $this->putJson("/api/v1/products/{$product->id}", ['fecha_vencimiento' => null])
            ->assertOk()
            ->assertJsonPath('data.fecha_vencimiento', null)
            ->assertJsonPath('data.estado_vencimiento', Product::VENCIMIENTO_SIN_FECHA);

        $this->assertNull($product->fresh()->fecha_vencimiento);
    }

    public function test_estado_vencimiento_distinguishes_por_vencer_and_vigente(): void
    {
        $branch = Branch::factory()->create();
        $porVencer = Product::factory()->create([
            'branch_id' => $branch->id,
            'fecha_vencimiento' => now('America/La_Paz')->addDays(30)->toDateString(),
        ]);
        $vigente = Product::factory()->create([
            'branch_id' => $branch->id,
            'fecha_vencimiento' => now('America/La_Paz')->addDays(31)->toDateString(),
        ]);

        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/products/{$porVencer->id}")
            ->assertOk()
            ->assertJsonPath('data.estado_vencimiento', Product::VENCIMIENTO_POR_VENCER);

        $this->getJson("/api/v1/products/{$vigente->id}")
            ->assertOk()
            ->assertJsonPath('data.estado_vencimiento', Product::VENCIMIENTO_VIGENTE);
    }

    public function test_listing_filters_by_vencimiento(): void
    {
        $branch = Branch::factory()->create();
        Product::factory()->expired()->create(['branch_id' => $branch->id, 'nombre' => 'Vencido']);
        Product::factory()->expiring()->create(['branch_id' => $branch->id, 'nombre' => 'PorVencer']);
        Product::factory()->create([
            'branch_id' => $branch->id,
            'nombre' => 'Vigente',
            'fecha_vencimiento' => now('America/La_Paz')->addDays(60)->toDateString(),
        ]);
        Product::factory()->create(['branch_id' => $branch->id, 'nombre' => 'SinFecha']);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/products?vencimiento=vencido')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'Vencido');

        $this->getJson('/api/v1/products?vencimiento=por_vencer')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombre', 'PorVencer');

        $this->getJson('/api/v1/products?vencimiento=otra')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['vencimiento']);
    }

    // ── Estado ─────────────────────────────────────────────

    public function test_changes_product_status(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('recepcionista', $branch);

        $this->patchJson("/api/v1/products/{$product->id}/status", [
            'estado' => Product::ESTADO_INACTIVO,
        ])->assertOk()
            ->assertJsonPath('data.estado', Product::ESTADO_INACTIVO);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'estado' => Product::ESTADO_INACTIVO,
        ]);
    }

    public function test_status_rejects_unknown_value(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/products/{$product->id}/status", [
            'estado' => 'borrador',
        ])->assertStatus(422)->assertJsonValidationErrors(['estado']);
    }

    // ── Permisos ───────────────────────────────────────────

    public function test_entrenador_cannot_create_product(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('entrenador', $branch);

        $this->postJson('/api/v1/products', $this->payload($branch))->assertForbidden();
        $this->assertSame(0, Product::count());
    }

    public function test_auditor_can_view_but_not_create_products(): void
    {
        Product::factory()->create();
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/products')->assertOk();

        $branch = Branch::factory()->create();
        $this->postJson('/api/v1/products', $this->payload($branch))->assertForbidden();
        $this->assertSame(1, Product::count());
    }
}
