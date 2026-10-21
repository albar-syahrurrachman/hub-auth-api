<?php

namespace Tests\Feature;

use App\Models\PhoneChangeOtp;
use App\Models\User;
use App\Services\ContactChangeOtpService;
use App\Services\WhatsAppNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhoneChangeOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_phone_change_checks_password_and_sends_otp_to_normalized_new_phone(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'phone' => '628123456789',
            'password' => Hash::make('current-password'),
        ]);
        $newPhone = '628987654321';

        $this->mock(WhatsAppNotifier::class)
            ->shouldReceive('sendOtp')
            ->once()
            ->with($newPhone, \Mockery::type('string'), 'phone-change');

        $this->postJson('/api/v1/request-phone-change', [
            'email' => $user->email,
            'current_password' => 'current-password',
            'new_phone' => '08987654321',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otpRecord = PhoneChangeOtp::where('user_uuid', $user->uuid)->firstOrFail();
        $this->assertSame($newPhone, $otpRecord->new_phone);
        $this->assertSame(0, $otpRecord->attempts);
    }

    public function test_request_phone_change_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'password' => Hash::make('current-password'),
        ]);

        $this->postJson('/api/v1/request-phone-change', [
            'email' => $user->email,
            'current_password' => 'wrong-password',
            'new_phone' => '628987654321',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('phone_change_otps', 0);
    }

    public function test_confirm_phone_change_updates_phone_after_valid_otp(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'phone' => '628123456789',
        ]);
        $newPhone = '628987654321';
        app(ContactChangeOtpService::class)->generatePhoneChangeOtp($user->uuid, $newPhone);
        $otpRecord = PhoneChangeOtp::where('user_uuid', $user->uuid)->firstOrFail();
        $otp = '246810';
        $otpRecord->update(['otp_hash' => Hash::make($otp)]);

        $this->postJson('/api/v1/confirm-phone-change', [
            'email' => $user->email,
            'new_phone' => '08987654321',
            'otp' => $otp,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.phone', $newPhone);

        $this->assertSame($newPhone, $user->fresh()->phone);
        $this->assertDatabaseMissing('phone_change_otps', ['user_uuid' => $user->uuid]);
    }

    public function test_confirm_phone_change_rejects_invalid_otp_without_updating_phone(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'phone' => '628123456789',
        ]);
        $newPhone = '628987654321';
        app(ContactChangeOtpService::class)->generatePhoneChangeOtp($user->uuid, $newPhone);

        $this->postJson('/api/v1/confirm-phone-change', [
            'email' => $user->email,
            'new_phone' => $newPhone,
            'otp' => '000000',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame('628123456789', $user->fresh()->phone);
    }
}
