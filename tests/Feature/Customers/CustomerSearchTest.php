<?php

namespace Tests\Feature\Customers;

use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerSearchTest extends TestCase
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

    public function test_can_search_by_name(): void
    {
        Customer::factory()->create(['nombres' => 'Guillermo', 'apellidos' => 'Zapata']);
        Customer::factory()->create(['nombres' => 'Rosa', 'apellidos' => 'Méndez']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=Guillermo')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.nombres', 'Guillermo');
    }

    public function test_can_search_by_exact_code(): void
    {
        Customer::factory()->create(['codigo' => '100077']);
        Customer::factory()->create(['codigo' => '100088']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=100077')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.codigo', '100077');
    }

    public function test_can_search_by_ci(): void
    {
        Customer::factory()->create(['ci' => '9988776']);
        Customer::factory()->create(['ci' => '1122334']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=9988776')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.ci', '9988776');
    }

    public function test_can_search_by_phone(): void
    {
        Customer::factory()->create(['celular' => '74445556']);
        Customer::factory()->create(['celular' => '70001111']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=74445556')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.celular', '74445556');
    }

    public function test_search_matches_apellidos_too(): void
    {
        Customer::factory()->create(['nombres' => 'Ana', 'apellidos' => 'Fernández']);
        Customer::factory()->create(['nombres' => 'Ana', 'apellidos' => 'Rojas']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=Fernández')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_search_requires_the_search_parameter(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);
    }

    public function test_list_is_paginated(): void
    {
        Customer::factory()->count(25)->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers?per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data.data')
            ->assertJsonPath('data.meta.total', 25)
            ->assertJsonPath('data.meta.per_page', 10)
            ->assertJsonStructure([
                'res',
                'data' => ['data', 'links', 'meta'],
            ]);
    }

    public function test_second_page_returns_the_remaining_customers(): void
    {
        Customer::factory()->count(15)->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers?per_page=10&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data.data')
            ->assertJsonPath('data.meta.current_page', 2);
    }

    public function test_list_defaults_to_active_customers(): void
    {
        Customer::factory()->create(['estado' => 'active']);
        Customer::factory()->inactive()->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.estado', 'active');
    }

    public function test_search_endpoint_filters_by_status_too(): void
    {
        Customer::factory()->create(['nombres' => 'Marco', 'estado' => 'active']);
        Customer::factory()->create(['nombres' => 'Marco', 'estado' => 'inactive']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=Marco&status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.estado', 'inactive');
    }

    public function test_user_without_permission_cannot_search(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/customers/search?search=Ana')->assertForbidden();
    }

    public function test_search_with_no_results_returns_an_empty_page(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/search?search=inexistente')
            ->assertOk()
            ->assertJsonCount(0, 'data.data')
            ->assertJsonPath('data.meta.total', 0);
    }
}
