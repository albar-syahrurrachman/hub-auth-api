<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $title }}</title>
    <style>
        @media only screen and (max-width: 600px) {
            .email-card {
                padding: 28px 20px !important;
            }

            .otp-code {
                font-size: 30px !important;
                letter-spacing: 6px !important;
            }
        }
    </style>
</head>
<body style="margin: 0; padding: 32px 12px; background-color: #F4F6F9; color: #334155; font-family: Arial, Helvetica, sans-serif; -webkit-text-size-adjust: 100%;">
    <div style="display: none; max-height: 0; overflow: hidden; opacity: 0; color: transparent;">
        Kode verifikasi keamanan Pastelindo ID Anda.
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #F4F6F9;">
        <tr>
            <td align="center">
                <table role="presentation" class="email-card" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 540px; padding: 32px 24px; background-color: #FFFFFF; border-radius: 12px;">
                    <tr>
                        <td>
                            <div style="padding-bottom: 24px; border-bottom: 1px solid #E2E8F0;">
                                <div style="color: #1E293B; font-size: 18px; font-weight: 700; letter-spacing: 1px;">PASTELINDO ID</div>
                                <div style="margin-top: 6px; color: #64748B; font-size: 13px; line-height: 1.5;">Layanan Autentikasi Akun Terpusat (CUKON &amp; Trolia)</div>
                            </div>

                            <h1 style="margin: 28px 0 20px; color: #1E293B; font-size: 22px; line-height: 1.35;">{{ $title }}</h1>
                            <p style="margin: 0 0 12px; color: #334155; font-size: 15px; line-height: 1.7;">Halo,</p>
                            <p style="margin: 0 0 24px; color: #475569; font-size: 15px; line-height: 1.7;">
                                Kami menerima permintaan untuk {{ $purpose }} pada akun ekosistem Pastelindo Anda. Gunakan kode verifikasi berikut untuk melanjutkan:
                            </p>

                            <div style="padding: 24px 16px; border: 1px solid #E2E8F0; border-radius: 8px; background-color: #F8FAFC; text-align: center;">
                                <div class="otp-code" style="color: #1E293B; font-size: 36px; font-weight: bold; letter-spacing: 8px; line-height: 1.3;">{{ $otp }}</div>
                            </div>

                            <p style="margin: 16px 0 24px; color: #64748B; font-size: 14px; text-align: center;">Kode berlaku selama 5 menit.</p>

                            <div style="padding: 12px; border: 1px solid #FDE68A; border-radius: 6px; background-color: #FFFBEB; color: #92400E; font-size: 13px; line-height: 1.6;">
                                <strong>PENTING:</strong> Demi keamanan akun Anda, jangan berikan kode OTP ini kepada siapa pun. Tim Pastelindo tidak pernah meminta kode ini.
                            </div>

                            <p style="margin: 24px 0 0; color: #64748B; font-size: 13px; line-height: 1.7;">
                                Email ini dibuat otomatis oleh sistem keamanan Pastelindo ID. Jika Anda tidak merasa melakukan permintaan ini, abaikan email ini.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding-top: 24px;">
                            <div style="padding-top: 18px; border-top: 1px solid #E2E8F0; color: #94A3B8; font-size: 12px; line-height: 1.6; text-align: center;">
                                &copy; {{ date('Y') }} PT Pastelindo. All rights reserved.
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
