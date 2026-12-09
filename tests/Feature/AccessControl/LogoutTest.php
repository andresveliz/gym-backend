<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('device-1')->plainTextToken;
        $other = $user->createToken('device-2')->plainTextToken;

        $this->withToken($current)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('message', 'Sesión cerrada.');

        $this->assertSame(1, $user->tokens()->count());

        // Feature tests share the app instance: drop the cached guard so the
        // next request re-resolves the (now deleted) token.
        $this->app['auth']->forgetGuards();

        $this->withToken($current)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();

        $this->withToken($other)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_logout_succeeds_without_persisted_token(): void
    {
        // Sanctum::actingAs injects a TransientToken with no record to delete.
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('res', true);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_inactive_user_cannot_logout(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_INACTIVE]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/logout')->assertStatus(403);
    }
}
