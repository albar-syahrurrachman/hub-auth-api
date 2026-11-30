<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAddress extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'user_uuid',
        'label',
        'recipient_name',
        'phone',
        'address_text',
        'benchmark',
        'latitude',
        'longitude',
        'is_primary',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'is_primary' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $address) {
            if ($address->is_primary && $address->user_id) {
                static::where('user_id', $address->user_id)
                    ->where('id', '!=', $address->id ?? 0)
                    ->update(['is_primary' => false]);
            }
        });

        static::updating(function (self $address) {
            if ($address->is_primary && $address->isDirty('is_primary') && $address->user_id) {
                static::where('user_id', $address->user_id)
                    ->where('id', '!=', $address->id)
                    ->update(['is_primary' => false]);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Format output yang serasi dengan Cukon dan Trolia
     */
    public function toEcosystemArray(): array
    {
        return [
            'id' => $this->id,
            'user_uuid' => $this->user_uuid,
            'label' => $this->label,
            'recipient_name' => $this->recipient_name,
            'phone' => $this->phone,
            'address_text' => $this->address_text,
            'benchmark' => $this->benchmark,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'is_primary' => (bool) $this->is_primary,

            // Cukon aliases
            'lat' => $this->latitude,
            'lng' => $this->longitude,
            'detail' => $this->address_text,
            'landmark' => $this->benchmark,

            // Trolia aliases
            'nama_penerima' => $this->recipient_name,
            'nomor_telepon' => $this->phone,
            'nomor_whatsapp' => $this->phone,
            'alamat_lengkap' => $this->address_text,
            'full_address' => $this->address_text,
            'patokan' => $this->benchmark,
            'is_utama' => (bool) $this->is_primary,

            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
