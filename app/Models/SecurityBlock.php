<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SecurityBlock extends Model
{
    protected $fillable = [
        'scope', 'security_device_id', 'user_id', 'rule_code', 'reason',
        'starts_at', 'blocked_until', 'released_at', 'escalation_level',
        'created_by', 'admin_note',
        'event_reset_id', 'request_reset_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'blocked_until' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function scopeEffective(Builder $query): Builder
    {
        return $query->whereNull('released_at')
            ->where('starts_at', '<=', now())
            ->where('blocked_until', '>', now());
    }

    public function device()
    {
        return $this->belongsTo(SecurityDevice::class, 'security_device_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
