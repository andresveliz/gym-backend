<?php

namespace Tests\Feature\Memberships;

use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\Promotion;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PromotionCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(MembershipPlan $plan): array
    {
        return [
            'nombre' => 'Promo Verano',
            'descripcion' => 'Descuento de temporada',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 15,
            'fecha_inicio' => now('America/La_Paz')->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(30)->toDateString(),
            'estado' => 'activo',
            'plan_ids' => [$plan->id],
        ];
    }

    // ── Registro ───────────────────────────────────────────

    public function test_super_admin_can_create_a_promotion_with_plans(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/promotions', $this->validPayload($plan))
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.nombre', 'Promo Verano')
            ->assertJsonPath('data.valor_descuento', 15);

        $promotion = Promotion::first();
        $this->assertNotNull($promotion);
        $this->assertTrue($promotion->plans()->whereKey($plan->id)->exists());
    }

    public function test_recepcionista_cannot_create_a_promotion(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->postJson('/api/v1/promotions', $this->validPayload($plan))
            ->assertForbidden();

        $this->assertSame(0, Promotion::count());
    }

    public function test_auditor_can_list_but_not_create_promotions(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/promotions')->assertOk();

        $this->postJson('/api/v1/promotions', $this->validPayload($plan))
            ->assertForbidden();
    }

    // ── Validación ─────────────────────────────────────────

    public function test_end_date_must_not_be_before_start_date(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload($plan);
        $payload['fecha_inicio'] = now('America/La_Paz')->addDays(10)->toDateString();
        $payload['fecha_fin'] = now('America/La_Paz')->toDateString();

        $this->postJson('/api/v1/promotions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin']);
    }

    public function test_percentage_cannot_exceed_one_hundred(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload($plan);
        $payload['valor_descuento'] = 150;

        $this->postJson('/api/v1/promotions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['valor_descuento']);
    }

    public function test_fixed_discount_must_be_greater_than_zero(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload($plan);
        $payload['tipo_descuento'] = 'fixed';
        $payload['valor_descuento'] = 0;

        $this->postJson('/api/v1/promotions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['valor_descuento']);
    }

    public function test_plan_ids_are_required(): void
    {
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload(MembershipPlan::factory()->create());
        unset($payload['plan_ids']);

        $this->postJson('/api/v1/promotions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan_ids']);
    }

    public function test_unknown_plan_id_is_rejected(): void
    {
        $plan = MembershipPlan::factory()->create();
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload($plan);
        $payload['plan_ids'] = [999999];

        $this->postJson('/api/v1/promotions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan_ids.0']);
    }

    // ── Edición ────────────────────────────────────────────

    public function test_updating_replaces_the_linked_plans(): void
    {
        $first = MembershipPlan::factory()->create();
        $second = MembershipPlan::factory()->create();
        $promotion = Promotion::factory()->create();
        $promotion->plans()->attach($first->id);

        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/promotions/{$promotion->id}", [
            'plan_ids' => [$second->id],
        ])->assertOk();

        $promotion->refresh();
        $this->assertTrue($promotion->plans()->whereKey($second->id)->exists());
        $this->assertFalse($promotion->plans()->whereKey($first->id)->exists());
    }

    public function test_updating_only_end_date_still_validates_against_start_date(): void
    {
        $promotion = Promotion::factory()->create([
            'fecha_inicio' => now('America/La_Paz')->addDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(20)->toDateString(),
        ]);
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/promotions/{$promotion->id}", [
            'fecha_fin' => now('America/La_Paz')->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['fecha_fin']);
    }

    // ── Estado ─────────────────────────────────────────────

    public function test_promotion_status_can_be_changed(): void
    {
        $promotion = Promotion::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/promotions/{$promotion->id}/status", [
            'estado' => 'inactivo',
        ])->assertOk()->assertJsonPath('data.estado', 'inactivo');
    }

    public function test_recepcionista_cannot_change_promotion_status(): void
    {
        $promotion = Promotion::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->patchJson("/api/v1/promotions/{$promotion->id}/status", [
            'estado' => 'inactivo',
        ])->assertForbidden();
    }

    // ── Listado ────────────────────────────────────────────

    public function test_list_can_filter_promotions_in_effect(): void
    {
        Promotion::factory()->create(['nombre' => 'Vigente']);
        Promotion::factory()->expired()->create(['nombre' => 'Vencida']);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/promotions?en_vigencia=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $this->assertSame('Vigente', $response->json('data.data.0.nombre'));
    }

    public function test_list_requires_permission(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/promotions')->assertForbidden();
    }

    public function test_missing_promotion_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/promotions/999999')->assertNotFound();
    }
}
