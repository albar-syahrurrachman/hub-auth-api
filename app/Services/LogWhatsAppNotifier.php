<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class LogWhatsAppNotifier implements WhatsAppNotifier
{
    public function sendOtp(string $phone, string $otp, string $purpose): void
    {
        Log::info('WhatsApp OTP generated', [
            'phone' => $phone,
            'otp' => $otp,
            'purpose' => $purpose,
        ]);
    }
}