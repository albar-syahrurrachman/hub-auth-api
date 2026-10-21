<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAppRegistration extends Model
{
    protected $fillable = [
        'user_uuid',
        'app_code',
        'first_registered_at',
    ];

    protected $casts = [
        'first_registered_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }
}
