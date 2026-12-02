<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FonnteWhatsAppNotifier implements WhatsAppNotifier
{
    public function sendOtp(string $phone, string $otp, string $purpose): void
    {
        $message = match ($purpose) {
            'password-reset' => "*PASTELINDO ID* — Verifikasi Keamanan\n\nHalo,\nKami menerima permintaan untuk *Reset Kata Sandi* pada akun ekosistem Pastelindo (CUKON & Trolia) Anda.\n\nGunakan kode verifikasi berikut:\n\nKODE OTP: *{$otp}*\n\nKode ini berlaku selama *5 menit*.\n\n*PERINGATAN KEAMANAN:*\n• Kode OTP ini bersifat *RAHASIA*.\n• JANGAN PERNAH memberikan kode ini kepada siapa pun, termasuk pihak yang mengatasnamakan staf atau Customer Service Pastelindo, CUKON, maupun Trolia.\n• Pihak kami *TIDAK PERNAH* meminta kode OTP untuk alasan apa pun.\n\nJika Anda tidak merasa melakukan permintaan ini, abaikan pesan ini. Akun Anda tetap aman.",
            'phone-change' => "*PASTELINDO ID* — Verifikasi Nomor Baru\n\nHalo,\nKami menerima permintaan untuk *Mengubah Nomor WhatsApp/HP* pada akun ekosistem Pastelindo Anda.\n\nGunakan kode verifikasi berikut untuk memverifikasi nomor baru ini:\n\nKODE OTP: *{$otp}*\n\nKode ini berlaku selama *5 menit*.\n\n*PERINGATAN KEAMANAN:*\n• Jangan berikan kode ini kepada siapa pun. Memberikan kode ini dapat menyebabkan nomor kontak akun Anda dialihkan.\n• Pihak kami *TIDAK PERNAH* meminta kode OTP untuk alasan apa pun.\n\nJika Anda tidak merasa melakukan permintaan ini, segera batalkan proses ini pada aplikasi.",
            default => "*PASTELINDO ID* — Verifikasi Keamanan\n\nHalo,\nBerikut adalah kode verifikasi akun ekosistem Pastelindo Anda:\n\nKODE OTP: *{$otp}*\n\nKode ini berlaku selama *5 menit*.\n\n*PERINGATAN KEAMANAN:*\n• Kode ini bersifat *RAHASIA*.\n• Jangan berikan kepada siapa pun termasuk staf atau layanan pelanggan kami.",
        };

        try {
            $gatewayUrl = rtrim((string) config('services.wa_gateway.url'), '/');
            if ($gatewayUrl !== '') {
                $response = Http::timeout(15)->withHeaders([
                    'X-API-Key' => (string) config('services.wa_gateway.api_key'),
                ])->post($gatewayUrl . '/api/send', [
                    'target' => $phone,
                    'message' => $message,
                    'session' => (string) config('services.wa_gateway.session', 'main'),
                    'project' => 'Hub Auth Ecosystem',
                ]);

                if (! $response->successful() || ($response->json('success') !== true && $response->json('status') !== true)) {
                    Log::error('Cogline WA Gateway send OTP failed.', [
                        'phone' => $phone,
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
                return;
            }

            $response = Http::withHeaders([
                'Authorization' => config('services.fonnte.token'),
            ])->asForm()->post('https://api.fonnte.com/send', [
                'target' => $phone,
                'message' => $message,
            ]);

            if (! $response->successful()) {
                Log::error('Fonnte send OTP failed.', [
                    'phone' => $phone,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return;
            }

            $data = $response->json();
            if (($data['status'] ?? null) !== true) {
                Log::error('Fonnte reported failure sending OTP.', [
                    'phone' => $phone,
                    'response' => $data,
                ]);
            }
        } catch (Throwable $e) {
            Log::error('Fonnte send OTP exception.', [
                'phone' => $phone,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}