<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_change_password_with_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('current-password'),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/change-password', [
                'identifier' => $user->email,
                'old_password' => 'current-password',
                'new_password' => 'new-password-123',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Kata sandi berhasil diperbarui.');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_change_password_rejects_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('current-password'),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/change-password', [
                'identifier' => $user->email,
                'old_password' => 'incorrect-password',
                'new_password' => 'new-password-123',
            ])
            ->assertBadRequest()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Kata sandi lama tidak sesuai.');

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
    }

    public function test_authenticated_user_can_change_password_using_phone_identifier(): void
    {
        $user = User::factory()->create([
            'phone' => '628123456789',
            'password' => Hash::make('current-password'),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/change-password', [
                'identifier' => '08123456789',
                'old_password' => 'current-password',
                'new_password' => 'new-password-123',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_change_password_requires_authenticated_sanctum_session(): void
    {
        $this->postJson('/api/v1/change-password', [
            'identifier' => 'user@example.com',
            'old_password' => 'current-password',
            'new_password' => 'new-password-123',
        ])->assertUnauthorized();
    }
}
