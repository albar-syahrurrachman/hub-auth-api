# Hub Auth API

Centralized authentication, user profile, address management, and Single Sign-On (SSO) identity service built with Laravel.

<p>
  <img src="https://img.shields.io/badge/PHP-8.3+-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP" />
  <img src="https://img.shields.io/badge/Laravel-13.x-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel" />
  <img src="https://img.shields.io/badge/Laravel_Sanctum-4.x-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Sanctum" />
  <img src="https://img.shields.io/badge/License-MIT-blue?style=flat-square" alt="License" />
</p>

## Key Features

- **Centralized Registration & Login:** Public v1 endpoints (`/api/v1/register`, `/api/v1/login`) issuing Sanctum tokens and managing session logout/account deletion.
- **Email & Phone OTP Recovery:** Password reset and verification flows via both email and WhatsApp/phone OTP (`/forgot-password/email`, `/forgot-password/phone`, `/verify-otp`).
- **Phone & Email Change Verification:** OTP-backed phone and email update workflows for authenticated users and internal services.
- **Single Sign-On (SSO) Ticket Exchange:** Internal ticket creation and validation endpoints (`/api/v1/internal/sso/create-ticket`, `/validate-ticket`) for cross-app authentication.
- **Internal Service Sync:** Secret-protected endpoints (`internal.secret` middleware) for registering existing users, syncing profiles, avatars, passwords, and user addresses.
- **Address Book API:** Full CRUD and primary-address management (`/api/v1/addresses`).

## Tech Stack

- **Language:** PHP `^8.3`
- **Framework:** Laravel `^13.17`
- **Authentication:** Laravel Sanctum `^4.0`
- **Testing:** PHPUnit `^12.5`, Mockery

## Screenshots

> **TODO:** Add architecture diagram or API documentation screenshots in `docs/screenshots/*.png`.

## Installation & Running

1. Clone the repository:
   ```bash
   git clone https://github.com/albar-syahrurrachman/hub-auth-api.git
   cd hub-auth-api
   ```
2. Install PHP dependencies:
   ```bash
   composer install
   ```
3. Configure environment variables:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Configure database, mail/SMTP, WhatsApp gateway, and internal secret values in `.env`.
4. Run database migrations:
   ```bash
   php artisan migrate
   ```
5. Start the application server and run tests:
   ```bash
   php artisan serve
   php artisan test
   ```

## Project Structure

```text
hub-auth-api/
├── app/             # Controllers, Models, Services, Middleware
├── config/          # Laravel & auth configurations
├── database/        # Migrations, factories, seeders
├── routes/
│   ├── api.php      # Public v1, Sanctum, and internal.secret routes
│   └── web.php
├── tests/           # Feature & Unit tests
├── .env.example
└── composer.json
```

## License

**TODO:** `composer.json` specifies `MIT`, but a `LICENSE` file has not been added to the repository root yet.
