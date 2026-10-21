<?php

namespace Tests\Feature;

use App\Models\EmailChangeOtp;
use App\Models\PhoneChangeOtp;
use App\Models\User;
use App\Services\WhatsAppNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InternalContactChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.internal_secret' => 'test-internal-secret']);
    }

    public function test_email_change_internal_accepts_user_uuid_without_identifier(): void
    {
        Mail::fake();
        $user = $this->user();
        $newEmail = 'uuid-email@example.com';

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/request-email-change', [
                'user_uuid' => $user->uuid,
                'password' => 'current-password',
                'new_email' => $newEmail,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otp = EmailChangeOtp::where('user_uuid', $user->uuid)
            ->where('new_email', $newEmail)
            ->firstOrFail();
        $otp->update(['otp_hash' => Hash::make('246810')]);

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/confirm-email-change', [
                'user_uuid' => $user->uuid,
                'new_email' => $newEmail,
                'otp' => '246810',
            ])
            ->assertOk()
            ->assertJsonPath('data.email', $newEmail);

        $this->assertSame($newEmail, $user->fresh()->email);
    }

    public function test_email_change_internal_preserves_identifier_lookup(): void
    {
        Mail::fake();
        $user = $this->user();
        $newEmail = 'identifier-email@example.com';

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/request-email-change', [
                'identifier' => $user->email,
                'password' => 'current-password',
                'new_email' => $newEmail,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otp = EmailChangeOtp::where('user_uuid', $user->uuid)
            ->where('new_email', $newEmail)
            ->firstOrFail();
        $otp->update(['otp_hash' => Hash::make('135790')]);

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/confirm-email-change', [
                'identifier' => $user->email,
                'new_email' => $newEmail,
                'otp' => '135790',
            ])
            ->assertOk()
            ->assertJsonPath('data.email', $newEmail);

        $this->assertSame($newEmail, $user->fresh()->email);
    }

    public function test_phone_change_internal_accepts_user_uuid_without_identifier(): void
    {
        $user = $this->user();
        $newPhone = '628987654321';
        $this->mock(WhatsAppNotifier::class)
            ->shouldReceive('sendOtp')
            ->once()
            ->with($newPhone, \Mockery::type('string'), 'phone-change');

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/request-phone-change', [
                'user_uuid' => $user->uuid,
                'password' => 'current-password',
                'new_phone' => $newPhone,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otp = PhoneChangeOtp::where('user_uuid', $user->uuid)
            ->where('new_phone', $newPhone)
            ->firstOrFail();
        $otp->update(['otp_hash' => Hash::make('246810')]);

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/confirm-phone-change', [
                'user_uuid' => $user->uuid,
                'new_phone' => $newPhone,
                'otp' => '246810',
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', $newPhone);

        $this->assertSame($newPhone, $user->fresh()->phone);
    }

    public function test_phone_change_internal_preserves_identifier_lookup(): void
    {
        $user = $this->user();
        $newPhone = '628987654322';
        $this->mock(WhatsAppNotifier::class)
            ->shouldReceive('sendOtp')
            ->once()
            ->with($newPhone, \Mockery::type('string'), 'phone-change');

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/request-phone-change', [
                'identifier' => $user->email,
                'password' => 'current-password',
                'new_phone' => $newPhone,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otp = PhoneChangeOtp::where('user_uuid', $user->uuid)
            ->where('new_phone', $newPhone)
            ->firstOrFail();
        $otp->update(['otp_hash' => Hash::make('135790')]);

        $this->withInternalSecret()
            ->postJson('/api/v1/internal/confirm-phone-change', [
                'identifier' => $user->email,
                'new_phone' => $newPhone,
                'otp' => '135790',
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', $newPhone);

        $this->assertSame($newPhone, $user->fresh()->phone);
    }

    private function user(): User
    {
        return User::factory()->create([
            'email' => 'owner@example.com',
            'phone' => '628123456789',
            'password' => Hash::make('current-password'),
        ]);
    }

    private function withInternalSecret(): static
    {
        return $this->withHeader('X-Internal-Secret', 'test-internal-secret');
    }
}
