<?php

namespace Tests\Feature\Settings;

use App\Domains\Branches\Models\Branch;
use App\Domains\Settings\Models\Setting;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SettingTest extends TestCase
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

    public function test_show_returns_default_guest_session_price(): void
    {
        $this->actingAsRole('admin-general');

        $this->getJson('/api/v1/settings/guest_session_price')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.key', 'guest_session_price')
            ->assertJsonPath('data.value', '15');
    }

    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/v1/settings/guest_session_price')
            ->assertUnauthorized();
    }

    public function test_show_rejects_unknown_key(): void
    {
        $this->actingAsRole('admin-general');

        $this->getJson('/api/v1/settings/unknown_key')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['key']);
    }

    public function test_update_changes_guest_session_price(): void
    {
        $this->actingAsRole('super-admin');

        $this->putJson('/api/v1/settings/guest_session_price', ['value' => 20])
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.value', '20');

        $this->assertSame('20', Setting::query()
            ->where('key', Setting::KEY_GUEST_SESSION_PRICE)
            ->value('value'));
    }

    public function test_update_is_forbidden_for_recepcionista(): void
    {
        $this->actingAsRole('recepcionista');

        $this->putJson('/api/v1/settings/guest_session_price', ['value' => 20])
            ->assertForbidden();
    }

    public function test_update_rejects_non_positive_value(): void
    {
        $this->actingAsRole('super-admin');

        $this->putJson('/api/v1/settings/guest_session_price', ['value' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['value']);

        $this->putJson('/api/v1/settings/guest_session_price', ['value' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['value']);
    }

    public function test_update_rejects_unknown_key(): void
    {
        $this->actingAsRole('super-admin');

        $this->putJson('/api/v1/settings/unknown_key', ['value' => 20])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['key']);
    }

    public function test_show_allows_branch_scoped_admin(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('admin-sucursal');
        $user->branches()->attach($branch->id);

        $this->getJson('/api/v1/settings/guest_session_price')
            ->assertOk()
            ->assertJsonPath('data.value', '15');
    }
}
