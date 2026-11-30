<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone) ?? '';

        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }

        return $phone;
    }

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'password',
        'avatar',
        'tanggal_lahir',
        'jenis_kelamin',
        'status_pernikahan',
        'date_of_birth',
        'gender',
        'marital_status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'tanggal_lahir' => 'date',
        'password' => 'hashed',
    ];

    public function getDateOfBirthAttribute(): mixed
    {
        return $this->tanggal_lahir;
    }

    public function setDateOfBirthAttribute(mixed $value): void
    {
        $this->tanggal_lahir = $value;
    }

    public function getGenderAttribute(): mixed
    {
        return $this->jenis_kelamin;
    }

    public function setGenderAttribute(mixed $value): void
    {
        if ($value === null) {
            $this->jenis_kelamin = null;

            return;
        }

        $this->jenis_kelamin = match (strtolower(trim((string) $value))) {
            'male', 'laki-laki' => 'Laki-laki',
            'female', 'perempuan' => 'Perempuan',
            default => throw new \InvalidArgumentException('Unsupported gender value.'),
        };
    }

    public function getMaritalStatusAttribute(): mixed
    {
        return $this->status_pernikahan;
    }

    public function setMaritalStatusAttribute(mixed $value): void
    {
        $this->status_pernikahan = self::normalizeMaritalStatus($value);
    }

    public function setStatusPernikahanAttribute(mixed $value): void
    {
        $this->attributes['status_pernikahan'] = self::normalizeMaritalStatus($value);
    }

    private static function normalizeMaritalStatus(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim((string) $value));
        $normalized = preg_replace('/[\s_]+/', ' ', $normalized) ?? $normalized;

        return match ($normalized) {
            'single', 'belum menikah' => 'Belum menikah',
            'married', 'sudah menikah' => 'Sudah menikah',
            'divorced', 'cerai' => 'Cerai',
            default => throw new \InvalidArgumentException('Unsupported marital status value.'),
        };
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $user) {
            if (empty($user->uuid)) {
                $user->uuid = (string) Str::uuid();
            }
        });
    }

    public function userAppRegistrations(): HasMany
    {
        return $this->hasMany(UserAppRegistration::class, 'user_uuid', 'uuid');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class, 'user_id');
    }
}
