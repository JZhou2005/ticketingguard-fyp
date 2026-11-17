<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SecurityAllowlistEntry extends Model
{
    protected $fillable = [
        'scope', 'security_device_id', 'user_id', 'ip_address', 'expires_at',
        'created_by', 'admin_note',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function scopeEffective(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }
}
