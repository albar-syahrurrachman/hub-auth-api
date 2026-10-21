<?php

namespace App\Services;

interface WhatsAppNotifier
{
    public function sendOtp(string $phone, string $otp, string $purpose): void;
}