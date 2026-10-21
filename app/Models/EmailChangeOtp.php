<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailChangeOtp extends Model
{
    protected $fillable = ['user_uuid', 'new_email', 'otp_hash', 'attempts', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];
}
