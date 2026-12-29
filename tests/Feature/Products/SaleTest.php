<?php

namespace Tests\Feature\Products;

use App\Domains\Branches\Models\Branch;
use App\Domains\Payments\Models\Payment;
use App\Domains\Products\Models\Product;
use App\Domains\Products\Models\Sale;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SaleTest extends TestCase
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

    /**
     * @param  list<array{product_id: int, cantidad: int}>  $items
     * @return array<string, mixed>
     */
    private function payload(Branch $branch, array $items, string $key = 'sale-key-000001'): array
    {
        return [
            'branch_id' => $branch->id,
            'idempotency_key' => $key,
            'metodo' => Payment::METODO_EFECTIVO,
            'items' => $items,
        ];
    }

    // ── Flujo feliz ────────────────────────────────────────

    public function test_sale_registers_items_stock_and_payment(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista', $branch);

        $protein = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 25, 'stock' => 10]);
        $bar = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 50, 'stock' => 5]);

        $response = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $protein->id, 'cantidad' => 2],
            ['product_id' => $bar->id, 'cantidad' => 1],
        ]))->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.total', 100)
            ->assertJsonPath('data.estado', Sale::ESTADO_ACTIVA)
            ->assertJsonPath('data.vendido_por', $user->id)
            ->assertJsonCount(2, 'data.items');

        $saleId = $response->json('data.id');

        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'branch_id' => $branch->id,
            'vendido_por' => $user->id,
            'total' => 100,
            'estado' => Sale::ESTADO_ACTIVA,
        ]);

        // Stock decremented atomically per item.
        $this->assertSame(8, $protein->fresh()->stock);
        $this->assertSame(4, $bar->fresh()->stock);

        // Price snapshots frozen at sale time.
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $saleId,
            'product_id' => $protein->id,
            'producto_nombre' => $protein->nombre,
            'cantidad' => 2,
            'precio_unitario' => 25,
            'subtotal' => 50,
        ]);

        // The charge is linked to the sale and to the logged-in user.
        $this->assertDatabaseHas('payments', [
            'sale_id' => $saleId,
            'membership_id' => null,
            'attendance_id' => null,
            'branch_id' => $branch->id,
            'importe' => 100,
            'metodo_pago' => Payment::METODO_EFECTIVO,
            'recibido_por' => $user->id,
        ]);
        $this->assertSame(1, Payment::count());
    }

    public function test_repeated_key_replays_without_double_charge(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 30, 'stock' => 10]);
        $items = [['product_id' => $product->id, 'cantidad' => 3]];

        $this->postJson('/api/v1/sales', $this->payload($branch, $items, 'sale-replay-01'))
            ->assertCreated();

        $this->postJson('/api/v1/sales', $this->payload($branch, $items, 'sale-replay-01'))
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.total', 90);

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_replay_with_a_different_cart_conflicts(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ], 'sale-conflict-01'))->assertCreated();

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 2],
        ], 'sale-conflict-01'))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(1, Sale::count());
        $this->assertSame(9, $product->fresh()->stock);
    }

    // ── Vendedor seleccionado (user_id) ────────────────────

    public function test_sale_records_selected_seller(): void
    {
        $branch = Branch::factory()->create();
        $operator = $this->actingAsRole('recepcionista', $branch);

        $seller = User::factory()->create();
        $seller->assignRole('recepcionista');
        $seller->branches()->attach($branch->id, ['is_default' => true]);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 40, 'stock' => 10]);

        $payload = $this->payload($branch, [['product_id' => $product->id, 'cantidad' => 1]]);
        $payload['user_id'] = $seller->id;

        $response = $this->postJson('/api/v1/sales', $payload)
            ->assertCreated()
            ->assertJsonPath('data.vendido_por', $seller->id)
            ->assertJsonPath('data.vendidoPor.id', $seller->id);

        $this->assertDatabaseHas('sales', [
            'id' => $response->json('data.id'),
            'vendido_por' => $seller->id,
        ]);

        // The charge keeps recording the authenticated operator.
        $this->assertDatabaseHas('payments', [
            'sale_id' => $response->json('data.id'),
            'recibido_por' => $operator->id,
        ]);
    }

    public function test_sale_defaults_to_authenticated_user_without_user_id(): void
    {
        $branch = Branch::factory()->create();
        $operator = $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.vendido_por', $operator->id);
    }

    public function test_rejects_seller_without_branch_access(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $outsider = User::factory()->create();
        $outsider->assignRole('recepcionista'); // sin sucursales asignadas

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $payload = $this->payload($branch, [['product_id' => $product->id, 'cantidad' => 1]]);
        $payload['user_id'] = $outsider->id;

        $this->postJson('/api/v1/sales', $payload)
            ->assertForbidden()
            ->assertJsonPath('res', false);

        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_rejects_nonexistent_user_id(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $payload = $this->payload($branch, [['product_id' => $product->id, 'cantidad' => 1]]);
        $payload['user_id'] = 999999;

        $this->postJson('/api/v1/sales', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user_id']);

        $this->assertSame(0, Sale::count());
    }

    public function test_replay_with_same_user_id_returns_original(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $seller = User::factory()->create();
        $seller->assignRole('recepcionista');
        $seller->branches()->attach($branch->id, ['is_default' => true]);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 30, 'stock' => 10]);
        $items = [['product_id' => $product->id, 'cantidad' => 2]];

        $first = $this->payload($branch, $items, 'sale-seller-01');
        $first['user_id'] = $seller->id;
        $this->postJson('/api/v1/sales', $first)->assertCreated();

        $second = $this->payload($branch, $items, 'sale-seller-01');
        $second['user_id'] = $seller->id;
        $this->postJson('/api/v1/sales', $second)
            ->assertOk()
            ->assertJsonPath('data.vendido_por', $seller->id);

        $this->assertSame(1, Sale::count());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_replay_with_different_user_id_conflicts(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $seller = User::factory()->create();
        $seller->assignRole('recepcionista');
        $seller->branches()->attach($branch->id, ['is_default' => true]);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);
        $items = [['product_id' => $product->id, 'cantidad' => 1]];

        $first = $this->payload($branch, $items, 'sale-seller-02');
        $first['user_id'] = $seller->id;
        $this->postJson('/api/v1/sales', $first)->assertCreated();

        // Same key but a different recorded seller → different operation.
        $this->postJson('/api/v1/sales', $this->payload($branch, $items, 'sale-seller-02'))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(1, Sale::count());
    }

    // ── Stock y disponibilidad ─────────────────────────────

    public function test_rejects_insufficient_stock_without_partial_records(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 1]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 2],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_rejects_product_of_another_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $foreign = Product::factory()->create(['branch_id' => $branchB->id, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branchA, [
            ['product_id' => $foreign->id, 'cantidad' => 1],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $foreign->fresh()->stock);
    }

    public function test_rejects_inactive_product(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->inactive()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Sale::count());
    }

    public function test_rejects_inactive_branch(): void
    {
        $branch = Branch::factory()->create(['status' => 'inactive']);
        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Sale::count());
    }

    public function test_expired_product_can_still_be_sold(): void
    {
        // Expiration is informational only: it never blocks a sale.
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->expired()->create([
            'branch_id' => $branch->id,
            'precio' => 20,
            'stock' => 5,
        ]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.total', 20);

        $this->assertSame(4, $product->fresh()->stock);
    }

    // ── Validación ─────────────────────────────────────────

    public function test_rejects_empty_items(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/sales', $this->payload($branch, []))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);
    }

    public function test_rejects_duplicated_product_in_cart(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
            ['product_id' => $product->id, 'cantidad' => 2],
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.product_id']);
    }

    public function test_rejects_zero_quantity(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 0],
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.cantidad']);
    }

    public function test_rejects_invalid_payment_method(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $payload = $this->payload($branch, [['product_id' => $product->id, 'cantidad' => 1]]);
        $payload['metodo'] = 'bitcoin';

        $this->postJson('/api/v1/sales', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['metodo']);
    }

    public function test_rejects_missing_idempotency_key(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $payload = $this->payload($branch, [['product_id' => $product->id, 'cantidad' => 1]]);
        unset($payload['idempotency_key']);

        $this->postJson('/api/v1/sales', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['idempotency_key']);
    }

    // ── Autorización ───────────────────────────────────────

    public function test_sale_denied_for_user_without_branch_access(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);
        $this->actingAsRole('recepcionista');

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertForbidden();

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_entrenador_cannot_sell(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);
        $this->actingAsRole('entrenador', $branch);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertForbidden();
    }

    public function test_auditor_can_view_sales_but_not_sell(): void
    {
        Sale::factory()->create();
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/sales')->assertOk();

        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);
        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertForbidden();
    }

    // ── Listado y detalle ──────────────────────────────────

    public function test_listing_is_scoped_to_user_branches(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        Sale::factory()->create(['branch_id' => $branchA->id]);
        Sale::factory()->create(['branch_id' => $branchB->id]);

        $this->actingAsRole('recepcionista', $branchA);

        $this->getJson('/api/v1/sales')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.branch_id', $branchA->id);
    }

    public function test_listing_filters_by_estado(): void
    {
        $branch = Branch::factory()->create();
        Sale::factory()->create(['branch_id' => $branch->id, 'estado' => Sale::ESTADO_ACTIVA]);
        Sale::factory()->voided()->create(['branch_id' => $branch->id]);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/sales?estado=anulada')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.estado', Sale::ESTADO_ANULADA);
    }

    public function test_show_returns_sale_detail_with_items_and_payment(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 40, 'stock' => 10]);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 2],
        ]))->assertCreated();

        $saleId = $created->json('data.id');

        $this->getJson("/api/v1/sales/{$saleId}")
            ->assertOk()
            ->assertJsonPath('data.total', 80)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.producto_nombre', $product->nombre)
            ->assertJsonPath('data.payment.importe', 80);
    }

    public function test_sale_payment_appears_in_payment_listing(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista', $branch);

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 60, 'stock' => 10]);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertCreated();

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sale_id', $created->json('data.id'))
            ->assertJsonPath('data.data.0.importe', 60);
    }

    // ── Anulación ──────────────────────────────────────────

    public function test_void_marks_sale_and_restores_stock(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('super-admin');

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 25, 'stock' => 10]);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 4],
        ]))->assertCreated();

        $this->assertSame(6, $product->fresh()->stock);

        $saleId = $created->json('data.id');

        $this->postJson("/api/v1/sales/{$saleId}/void", ['motivo' => 'Cobro duplicado'])
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.estado', Sale::ESTADO_ANULADA)
            ->assertJsonPath('data.motivo_anulacion', 'Cobro duplicado')
            ->assertJsonPath('data.anulada_por', $user->id);

        $this->assertSame(10, $product->fresh()->stock);

        // Nothing is deleted: sale, items and payment stay as history.
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Payment::count());
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'estado' => Sale::ESTADO_ANULADA,
            'anulada_por' => $user->id,
        ]);
        $this->assertNotNull(Sale::find($saleId)->fecha_anulacion);
    }

    public function test_double_void_conflicts(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertCreated();

        $saleId = $created->json('data.id');

        $this->postJson("/api/v1/sales/{$saleId}/void", ['motivo' => 'Primera anulación'])
            ->assertOk();

        $this->postJson("/api/v1/sales/{$saleId}/void", ['motivo' => 'Segunda anulación'])
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        // Stock returned exactly once.
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_recepcionista_cannot_void(): void
    {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $this->actingAsRole('recepcionista', $branch);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertCreated();

        $this->postJson("/api/v1/sales/{$created->json('data.id')}/void", [
            'motivo' => 'Error del cajero',
        ])->assertForbidden();

        $this->assertSame(Sale::ESTADO_ACTIVA, Sale::first()->estado);
        $this->assertSame(9, $product->fresh()->stock);
    }

    public function test_void_requires_motivo(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $product = Product::factory()->create(['branch_id' => $branch->id, 'stock' => 10]);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertCreated();

        $this->postJson("/api/v1/sales/{$created->json('data.id')}/void", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motivo']);
    }

    public function test_void_returns_404_for_missing_sale(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/sales/999999/void', ['motivo' => 'Nada que anular'])
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    // ── Reportes ───────────────────────────────────────────

    public function test_income_report_excludes_voided_sale(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 100, 'stock' => 10]);

        $created = $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 1],
        ]))->assertCreated();

        $today = now('America/La_Paz')->toDateString();

        $this->getJson("/api/v1/reports/incomes?fecha_inicio={$today}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('data.total_pagos', 1)
            ->assertJsonPath('data.total_importe', 100);

        $this->postJson("/api/v1/sales/{$created->json('data.id')}/void", [
            'motivo' => 'Se arrepintió el cliente',
        ])->assertOk();

        $this->getJson("/api/v1/reports/incomes?fecha_inicio={$today}&fecha_fin={$today}")
            ->assertOk()
            ->assertJsonPath('data.total_pagos', 0)
            ->assertJsonPath('data.total_importe', 0);
    }

    public function test_sale_income_counts_in_dashboard_month_total(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $product = Product::factory()->create(['branch_id' => $branch->id, 'precio' => 45, 'stock' => 10]);

        $this->postJson('/api/v1/sales', $this->payload($branch, [
            ['product_id' => $product->id, 'cantidad' => 2],
        ]))->assertCreated();

        $this->getJson('/api/v1/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('data.ingresos_mes', 90);
    }
}
