<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SecurityDevice extends Model
{
    protected $fillable = [
        'token_hash', 'fingerprint_hash', 'first_ip_address', 'last_ip_address', 'browser_family',
        'os_family', 'first_seen_at', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function successfulLogins()
    {
        return $this->hasMany(DeviceUserLogin::class);
    }

    public function scopeRecentlyCreated(Builder $query, int $minutes = 10): Builder
    {
        return $query->where('first_seen_at', '>=', now()->subMinutes($minutes));
    }
}
