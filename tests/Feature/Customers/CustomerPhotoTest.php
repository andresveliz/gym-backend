<?php

namespace Tests\Feature\Customers;

use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        Storage::fake('public');
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    private function customer(): Customer
    {
        return Customer::factory()->create();
    }

    public function test_can_upload_a_jpeg_photo(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('cliente.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('message', 'Fotografía actualizada.');

        $path = $customer->fresh()->fotografia;
        $this->assertNotNull($path);
        $this->assertStringStartsWith('customers/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_photo_response_contains_a_public_url(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $response = $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('cliente.png'),
        ])->assertOk();

        $this->assertStringContainsString('/storage/customers/', $response->json('data.fotografia'));
    }

    public function test_can_upload_png_and_webp_formats(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('cliente.png'),
        ])->assertOk();

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('cliente.webp'),
        ])->assertOk();

        $this->assertNotNull($customer->fresh()->fotografia);
    }

    public function test_invalid_format_is_rejected(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->create('malicioso.gif', 10, 'image/gif'),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fotografia']);

        $this->assertNull($customer->fresh()->fotografia);
    }

    public function test_oversized_photo_is_rejected(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => $this->largeJpeg(),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fotografia']);

        $this->assertNull($customer->fresh()->fotografia);
    }

    public function test_missing_photo_file_is_rejected(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fotografia']);
    }

    public function test_uploading_replaces_the_previous_photo_safely(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('primera.jpg'),
        ])->assertOk();

        $firstPath = $customer->fresh()->fotografia;
        Storage::disk('public')->assertExists($firstPath);

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('segunda.jpg'),
        ])->assertOk();

        $secondPath = $customer->fresh()->fotografia;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertMissing($firstPath);
    }

    public function test_can_delete_a_photo(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('cliente.jpg'),
        ])->assertOk();

        $path = $customer->fresh()->fotografia;

        $this->deleteJson("/api/v1/customers/{$customer->id}/photo")
            ->assertOk()
            ->assertJsonPath('data.fotografia', null);

        $this->assertNull($customer->fresh()->fotografia);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_deleting_a_photo_that_does_not_exist_returns_404(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/customers/{$customer->id}/photo")->assertNotFound();
    }

    public function test_user_without_permission_cannot_upload_photo(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('entrenador');

        $this->postJson("/api/v1/customers/{$customer->id}/photo", [
            'fotografia' => UploadedFile::fake()->image('cliente.jpg'),
        ])->assertForbidden();

        $this->assertNull($customer->fresh()->fotografia);
    }

    public function test_user_without_permission_cannot_delete_photo(): void
    {
        $customer = $this->customer();
        Storage::disk('public')->put('customers/existente.jpg', 'contenido');
        $customer->update(['fotografia' => 'customers/existente.jpg']);
        $this->actingAsRole('entrenador');

        $this->deleteJson("/api/v1/customers/{$customer->id}/photo")->assertForbidden();

        $this->assertNotNull($customer->fresh()->fotografia);
        Storage::disk('public')->assertExists('customers/existente.jpg');
    }

    public function test_photo_of_missing_customer_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/customers/999999/photo', [
            'fotografia' => UploadedFile::fake()->image('cliente.jpg'),
        ])->assertNotFound();
    }

    /**
     * Real JPEG larger than 2 MB so the size rule (not the format rule)
     * is the one that rejects it.
     */
    private function largeJpeg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gym_photo_').'.jpg';

        $image = imagecreatetruecolor(1800, 1800);

        for ($y = 0; $y < 1800; $y++) {
            for ($x = 0; $x < 1800; $x++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }

        imagejpeg($image, $path, 95);
        imagedestroy($image);

        return new UploadedFile($path, 'grande.jpg', 'image/jpeg', null, true);
    }
}
