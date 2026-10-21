<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_requests_return_json_401(): void
    {
        foreach (['/api/v1/me', '/api/profile'] as $path) {
            $this->getJson($path)
                ->assertStatus(401)
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Unauthenticated',
                ]);
        }
    }

    public function test_customer_profile_returns_demographic_fields_from_authenticated_user(): void
    {
        $user = User::factory()->create([
            'tanggal_lahir' => '1990-01-02',
            'jenis_kelamin' => 'Laki-laki',
            'status_pernikahan' => 'Sudah menikah',
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.date_of_birth', '1990-01-02')
            ->assertJsonPath('data.gender', 'Laki-laki')
            ->assertJsonPath('data.marital_status', 'Sudah menikah')
            ->assertJsonPath('data.tanggal_lahir', '1990-01-02')
            ->assertJsonPath('data.jenis_kelamin', 'Laki-laki')
            ->assertJsonPath('data.status_pernikahan', 'Sudah menikah');

        $this->actingAs($user)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.user_uuid', $user->uuid);
    }
}
