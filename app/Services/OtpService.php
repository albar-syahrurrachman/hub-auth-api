<?php

namespace App\Services;

use App\Models\PhoneOtp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class OtpService
{
    public function __construct(private readonly WhatsAppNotifier $notifier)
    {
    }

    public function generate(string $phone): void
    {
        PhoneOtp::where('phone', $phone)->delete();

        $otp = (string) random_int(100000, 999999);

        PhoneOtp::create([
            'phone' => $phone,
            'otp_hash' => Hash::make($otp),
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->notifier->sendOtp($phone, $otp, 'password-reset');
    }

    public function verify(string $phone, string $otp): ?string
    {
        $record = PhoneOtp::where('phone', $phone)->latest('id')->first();

        if (! $record || $record->verified_at || $record->expires_at->isPast() || $record->attempts >= 5) {
            return null;
        }

        if (! Hash::check($otp, $record->otp_hash)) {
            $record->increment('attempts');

            return null;
        }

        $resetToken = Str::random(64);
        $record->forceFill([
            'verified_at' => now(),
            'reset_token' => Hash::make($resetToken),
            'reset_token_expires_at' => now()->addMinutes(10),
        ])->save();

        return $resetToken;
    }

    public function validateResetToken(string $phone, string $resetToken): ?PhoneOtp
    {
        $record = PhoneOtp::where('phone', $phone)
            ->whereNotNull('verified_at')
            ->latest('id')
            ->first();

        if (! $record || ! $record->reset_token_expires_at || $record->reset_token_expires_at->isPast()) {
            return null;
        }

        return Hash::check($resetToken, $record->reset_token) ? $record : null;
    }

    public function invalidate(PhoneOtp $record): void
    {
        $record->delete();
    }
}