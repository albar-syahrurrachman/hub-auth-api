<?php

namespace App\Services;

use App\Models\EmailChangeOtp;
use App\Models\PhoneChangeOtp;
use Illuminate\Support\Facades\Hash;

class ContactChangeOtpService
{
    public function generateEmailChangeOtp(string $userUuid, string $newEmail): string
    {
        EmailChangeOtp::where('user_uuid', $userUuid)->where('new_email', $newEmail)->delete();
        $otp = (string) random_int(100000, 999999);
        EmailChangeOtp::create([
            'user_uuid' => $userUuid,
            'new_email' => $newEmail,
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        return $otp;
    }

    public function verifyEmailChangeOtp(string $userUuid, string $newEmail, string $otp): bool
    {
        $record = EmailChangeOtp::where('user_uuid', $userUuid)->where('new_email', $newEmail)->latest('id')->first();
        if (! $record || $record->expires_at->isPast() || $record->attempts >= 5) {
            return false;
        }

        if (! Hash::check($otp, $record->otp_hash)) {
            $record->increment('attempts');

            return false;
        }

        $record->delete();

        return true;
    }

    public function generatePhoneChangeOtp(string $userUuid, string $newPhone): string
    {
        PhoneChangeOtp::where('user_uuid', $userUuid)->where('new_phone', $newPhone)->delete();
        $otp = (string) random_int(100000, 999999);
        PhoneChangeOtp::create([
            'user_uuid' => $userUuid,
            'new_phone' => $newPhone,
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        return $otp;
    }

    public function verifyPhoneChangeOtp(string $userUuid, string $newPhone, string $otp): bool
    {
        $record = PhoneChangeOtp::where('user_uuid', $userUuid)->where('new_phone', $newPhone)->latest('id')->first();
        if (! $record || $record->expires_at->isPast() || $record->attempts >= 5) {
            return false;
        }

        if (! Hash::check($otp, $record->otp_hash)) {
            $record->increment('attempts');

            return false;
        }

        $record->delete();

        return true;
    }
}
