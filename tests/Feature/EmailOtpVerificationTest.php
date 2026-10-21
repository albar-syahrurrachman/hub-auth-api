<?php

namespace Tests\Feature;

use App\Models\EmailOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmailOtpVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_wrong_email_otp_is_rejected_without_changing_password(): void
    {
        $user = User::factory()->create([
            'email' => 'otp@example.com',
            'password' => Hash::make('original-password'),
        ]);
        $this->createOtp($user->email, '778804');

        $this->postJson('/api/v1/reset-password/email', [
            'email' => $user->email,
            'otp' => '778803',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])
            ->assertUnprocessable()
            ->assertExactJson([
                'success' => false,
                'status' => 'error',
                'message' => 'Kode OTP tidak valid atau sudah kadaluarsa',
            ]);

        $this->assertTrue(Hash::check('original-password', $user->fresh()->password));
        $this->assertDatabaseHas('email_otps', [
            'email' => $user->email,
            'attempts' => 1,
        ]);
    }

    public function test_expired_email_otp_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'otp@example.com']);
        $this->createOtp($user->email, '778804', now()->subMinute());

        $this->postJson('/api/v1/reset-password/email', [
            'email' => $user->email,
            'otp' => '778804',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])
            ->assertUnprocessable()
            ->assertExactJson([
                'success' => false,
                'status' => 'error',
                'message' => 'Kode OTP tidak valid atau sudah kadaluarsa',
            ]);
    }

    public function test_matching_email_otp_is_required_for_success(): void
    {
        $user = User::factory()->create(['email' => 'otp@example.com']);
        $this->createOtp($user->email, '778804');

        $this->postJson('/api/v1/reset-password/email', [
            'email' => $user->email,
            'otp' => '778804',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Kode OTP valid');

        $this->assertTrue(Hash::check('replacement-password', $user->fresh()->password));
        $this->assertDatabaseMissing('email_otps', ['email' => $user->email]);
    }

    public function test_email_otp_verification_succeeds_without_consuming_otp_or_resetting_password(): void
    {
        $user = User::factory()->create([
            'email' => 'otp@example.com',
            'password' => Hash::make('original-password'),
        ]);
        $this->createOtp($user->email, '778804');

        $this->postJson('/api/v1/verify-otp/email', [
            'email' => $user->email,
            'otp' => '778804',
        ])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'status' => 'success',
                'message' => 'Kode OTP valid.',
            ]);

        $this->assertTrue(Hash::check('original-password', $user->fresh()->password));
        $this->assertDatabaseHas('email_otps', ['email' => $user->email]);
    }

    public function test_email_otp_verification_rejects_wrong_and_expired_codes(): void
    {
        $wrongCodeUser = User::factory()->create(['email' => 'wrong@example.com']);
        $expiredCodeUser = User::factory()->create(['email' => 'expired@example.com']);
        $this->createOtp($wrongCodeUser->email, '778804');
        $this->createOtp($expiredCodeUser->email, '778804', now()->subMinute());

        foreach ([
            [$wrongCodeUser->email, '778803'],
            [$expiredCodeUser->email, '778804'],
            ['missing@example.com', '778804'],
        ] as [$email, $otp]) {
            $this->postJson('/api/v1/verify-otp/email', [
                'email' => $email,
                'otp' => $otp,
            ])
                ->assertUnprocessable()
                ->assertExactJson([
                    'success' => false,
                    'status' => 'error',
                    'message' => 'Kode OTP salah atau telah kadaluarsa.',
                ]);
        }
    }

    private function createOtp(string $email, string $otp, ?\DateTimeInterface $expiresAt = null): void
    {
        EmailOtp::create([
            'email' => $email,
            'otp_hash' => Hash::make($otp),
            'expires_at' => $expiresAt ?? now()->addMinutes(2),
        ]);
    }
}