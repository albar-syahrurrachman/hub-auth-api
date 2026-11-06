<p align="center">
  <img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="220" alt="Laravel Architecture">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Architecture-Central%20Identity%20Provider%20(IdP)-1D4ED8?style=flat-square" alt="IdP Architecture">
  <img src="https://img.shields.io/badge/SSO-Ticket%20Exchange%20Gateway-047857?style=flat-square" alt="SSO Gateway">
  <img src="https://img.shields.io/badge/OTP%20Engine-WhatsApp%20%7C%20SMTP%20Email-B45309?style=flat-square" alt="OTP Engine">
  <img src="https://img.shields.io/badge/Protection-Zero--Trust%20Internal%20Secret-BE123C?style=flat-square" alt="Zero-Trust Protection">
</p>

# Hub Auth API

**Hub Auth API** adalah infrastruktur layanan autentikasi terpusat (*Central Authentication Service*) dan gerbang *Single Sign-On* (SSO) tingkat enterprise yang menjadi tulang punggung identitas digital bagi seluruh ekosistem aplikasi perusahaan (seperti Cukon, Trolia, dan layanan internal lainnya).

Sistem ini memastikan bahwa satu identitas pengguna dapat digunakan secara aman, konsisten, dan terfederasi ke berbagai platform tanpa redundansi basis data otentikasi.

---

## Arsitektur & Peran Ekosistem

Hub Auth bertindak sebagai *Federated Identity Provider* (IdP) dengan model interkoneksi:

```text
               ┌───────────────────────────────┐
               │         HUB AUTH API          │
               │   (Central Identity & SSO)    │
               └──┬─────────────────────────┬──┘
                  │                         │
      (SSO / REST / Webhook)    (SSO / REST / Webhook)
                  │                         │
                  ▼                         ▼
      ┌───────────────────────┐ ┌───────────────────────┐
      │         CUKON         │ │        TROLIA         │
      │  (On-Demand Grooming) │ │  (Smart Canteen App)  │
      └───────────────────────┘ └───────────────────────┘
```

---

## Fitur & Spesifikasi Teknis Enterprise

- **Single Sign-On (SSO) Ticket Gateway**:
  Mekanisme pertukaran tiket otentikasi sementara (*short-lived cryptographic ticket*) yang memungkinkan pengguna berpindah aplikasi tanpa harus memasukkan kredensial berulang kali.
- **Federasi Akun Multi-Aplikasi (`UserAppRegistration`)**:
  Pencatatan dan pemetaan status registrasi pengguna ke masing-masing aplikasi klien secara otomatis saat login pertama kali, memungkinkan audit akses per ekosistem produk.
- **Dual OTP Verification Engine (WhatsApp & Email)**:
  Layanan pengiriman One-Time Password (OTP) multi-kanal menggunakan integrasi **Fonnte WhatsApp API Gateway** dan **SMTP Mailer** untuk pendaftaran, lupa password, serta validasi pergantian kontak sensitif.
- **Normalisasi Nomor Kontak Nasional & Internasional (`NormalizeUserPhones`)**:
  Perintah konsol dan filter otomatis untuk menstandarkan format nomor ponsel ke standar telekomunikasi resmi (menangani awalan `08`, `628`, dan standar E.164) untuk mencegah akun ganda.
- **Jalur Komunikasi Aman Antar-Microservice (`X-Internal-Secret`)**:
  Middleware verifikasi tanda tangan rahasia untuk memfasilitasi sinkronisasi profil, penonaktifan akun, dan reset sandi langsung dari server backend klien secara *machine-to-machine*.
- **Pencabutan Sesi Lintas Perangkat (Fleet-Wide Session Revocation)**:
  Fitur pemutusan sesi secara instan, baik untuk sesi saat ini maupun seluruh sesi yang terdaftar (`logout-all`), jika terdeteksi anomali keamanan pada akun.
- **Anti Brute-Force & Rate Limiting**:
  Pembatasan frekuensi percobaan otentikasi bertingkat untuk mencegah serangan penyerangan kata sandi dan pembajakan OTP.

---

## Struktur Direktori

```text
hub-auth-api/
├── app/
│   ├── Console/Commands/   # Routine maintenance (Normalisasi nomor telepon, session cleanup)
│   ├── Http/Controllers/   # Controller endpoint API v1 (Login, Register, SSO, OTP, Me)
│   ├── Http/Middleware/    # Middleware pengaman (VerifyInternalSecret, Sanctum, Throttle)
│   ├── Models/             # Model data (User, UserAppRegistration, EmailOtp, PhoneOtp)
│   └── Services/           # Modul bisnis (OtpService, WhatsAppNotifier, FonnteGateway, ProfilePayload)
├── bootstrap/              # Inisialisasi engine framework Laravel
├── config/                 # Konfigurasi keamanan, waktu kadaluarsa OTP, mailer, dan basis data
├── database/migrations/    # Skema tabel identitas, registrasi aplikasi, dan tiket sesi
├── routes/api.php          # Definisi endpoint publik v1 dan rute internal private
└── README.md
```

---

## Panduan Instalasi & Menjalankan Server

### Prasyarat

- PHP >= 8.2 dengan ekstensi `curl`, `mbstring`, `openssl`, `pdo_mysql`.
- Composer package manager.
- MySQL atau PostgreSQL Server.

### Langkah Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Server autentikasi akan aktif pada `http://127.0.0.1:8000`.

---

## Dokumentasi Endpoint Utama (API v1)

### 1. Jalur Publik & Klien

| Metode | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `POST` | `/api/v1/register` | Pendaftaran akun pengguna baru ke ekosistem terpusat |
| `POST` | `/api/v1/login` | Autentikasi kredensial & penerbitan bearer token Sanctum |
| `POST` | `/api/v1/sso/create-ticket` | Penerbitan tiket Single Sign-On sementara |
| `POST` | `/api/v1/forgot-password/phone` | Pengiriman OTP pemulihan kata sandi via WhatsApp |
| `POST` | `/api/v1/forgot-password/email` | Pengiriman OTP pemulihan kata sandi via Email |
| `POST` | `/api/v1/verify-otp` | Validasi kode OTP yang diinputkan pengguna |
| `POST` | `/api/v1/reset-password/phone` | Penetapan kata sandi baru pasca-validasi OTP |

### 2. Jalur Terautentikasi (Bearer Token)

| Metode | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/api/v1/me` | Mengambil detail profil dan aplikasi terdaftar |
| `POST` | `/api/v1/change-password` | Pembaruan kata sandi pengguna secara mandiri |
| `POST` | `/api/v1/logout` | Menghapus token sesi pada perangkat saat ini |
| `POST` | `/api/v1/logout-all` | Membatalkan seluruh token sesi di semua perangkat |

### 3. Jalur Internal Microservice (Header: `X-Internal-Secret`)

| Metode | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `POST` | `/api/v1/internal/register-existing` | Pendaftaran identitas yang berasal dari migrasi sistem |
| `POST` | `/api/v1/internal/update-profile` | Sinkronisasi perubahan nama/data profil antar-server |
| `POST` | `/api/v1/internal/update-password` | Sinkronisasi pembaruan kata sandi dari backend klien |
| `POST` | `/api/v1/internal/sso/validate-ticket` | Verifikasi validitas tiket SSO dari aplikasi klien |
| `POST` | `/api/v1/internal/delete-account` | Penonaktifan dan penghapusan identitas terpusat |

---

## Standar Keamanan & Kerahasiaan Lingkungan

1. **Zero Exposure Policy**: Nilai `INTERNAL_SECRET_KEY`, kredensial WhatsApp Gateway, SMTP password, dan kredensial database **tidak boleh** disimpan di dalam version control publik.
2. **Kriptografi Teruji**: Penyimpanan kata sandi wajib menggunakan algoritma satu arah berstandar industri (bcrypt/Argon2id).
3. **Isolasi Lingkungan**: Server produksi harus menerapkan pembatasan firewall (IP whitelisting) untuk endpoint `/api/v1/internal/*` sehingga hanya dapat diakses oleh server aplikasi resmi.

---

## Tim Infrastruktur & Keamanan Informasi

Untuk kebutuhan koordinasi teknis, integrasi sistem baru, atau rotasi kredensial internal:

- **Divisi Infrastruktur & Keamanan**: [support@cgn.my.id](mailto:support@cgn.my.id)
- **Koordinator Rekayasa Perangkat Lunak**: [albars2020@gmail.com](mailto:albars2020@gmail.com) | [+62 819-9060-8817](https://wa.me/6281990608817)

---

## Hak Cipta & Kepemilikan

© 2026 Cogline Tech Infrastructure. All rights reserved.  
Seluruh spesifikasi, skema keamanan, dan kode program ini merupakan aset berharga perusahaan dan tidak diperkenankan untuk disebarluaskan tanpa izin tertulis.
