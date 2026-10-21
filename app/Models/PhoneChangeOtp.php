<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhoneChangeOtp extends Model
{
    protected $fillable = ['user_uuid', 'new_phone', 'otp_hash', 'attempts', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];
}
