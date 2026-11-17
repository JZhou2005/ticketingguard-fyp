<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceUserLogin extends Model
{
    protected $fillable = [
        'security_device_id', 'user_id', 'first_success_at', 'last_success_at', 'trusted_at',
    ];

    protected function casts(): array
    {
        return [
            'first_success_at' => 'datetime',
            'last_success_at' => 'datetime',
            'trusted_at' => 'datetime',
        ];
    }
}
