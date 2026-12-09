<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function attempt(string $email, string $password): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => $password,
        ]);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->attempt($user->email, 'wrong-password')->assertStatus(401);
        }

        $this->attempt($user->email, 'secret123')
            ->assertStatus(429)
            ->assertJsonPath('res', false)
            ->assertHeader('Retry-After');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_rate_limit_key_is_scoped_by_email(): void
    {
        $locked = User::factory()->create(['password' => 'secret123']);
        $other = User::factory()->create(['password' => 'secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->attempt($locked->email, 'wrong-password')->assertStatus(401);
        }

        $this->attempt($other->email, 'secret123')->assertOk();
    }

    public function test_successful_login_clears_the_rate_limit_counter(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);

        for ($i = 0; $i < 4; $i++) {
            $this->attempt($user->email, 'wrong-password')->assertStatus(401);
        }

        $this->attempt($user->email, 'secret123')->assertOk();

        for ($i = 0; $i < 4; $i++) {
            $this->attempt($user->email, 'wrong-password')->assertStatus(401);
        }

        $this->attempt($user->email, 'secret123')->assertOk();
    }

    public function test_inactive_user_attempts_count_toward_the_rate_limit(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
            'status' => User::STATUS_INACTIVE,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->attempt($user->email, 'secret123')->assertStatus(403);
        }

        $this->attempt($user->email, 'secret123')->assertStatus(429);
    }

    public function test_rate_limit_response_uses_standard_error_envelope(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->attempt($user->email, 'wrong-password');
        }

        $this->attempt($user->email, 'secret123')
            ->assertStatus(429)
            ->assertJsonStructure(['res', 'message'])
            ->assertJsonPath('res', false);
    }
}
