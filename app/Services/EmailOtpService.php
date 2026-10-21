<?php

namespace App\Services;

use App\Models\EmailOtp;
use Illuminate\Support\Facades\Hash;

class EmailOtpService
{
    public function generate(string $email): string
    {
        EmailOtp::where('email', $email)->delete();

        $otp = (string) random_int(100000, 999999);

        EmailOtp::create([
            'email' => $email,
            'otp_hash' => Hash::make($otp),
            'expires_at' => now()->addMinutes(5),
        ]);

        return $otp;
    }

    public function verifyAndConsume(string $email, string $otp): bool
    {
        $record = $this->findValidRecord($email, $otp);

        if (! $record) {
            return false;
        }

        $record->delete();

        return true;
    }

    public function verify(string $email, string $otp): bool
    {
        return $this->findValidRecord($email, $otp) !== null;
    }

    private function findValidRecord(string $email, string $otp): ?EmailOtp
    {
        $record = EmailOtp::where('email', $email)->latest('id')->first();

        if (! $record || $record->expires_at->isPast() || $record->attempts >= 5) {
            return null;
        }

        if (! Hash::check($otp, $record->otp_hash)) {
            $record->increment('attempts');

            return null;
        }

        return $record;
    }
}
