<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AdminAlert extends Model
{
    protected $fillable = [
        'blacklisted_ip_id', 'type', 'attempted_email', 'failed_attempts',
        'acknowledged_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function blacklistedIp()
    {
        return $this->belongsTo(BlacklistedIp::class);
    }

    public function scopeActionable(Builder $query): Builder
    {
        return $query->whereNull('resolved_at')
            ->whereHas('blacklistedIp', fn (Builder $query) => $query->effective());
    }

    public function scopeUnreviewed(Builder $query): Builder
    {
        return $query->actionable()->whereNull('acknowledged_at');
    }
}
