<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BlacklistedIp extends Model
{
    protected $fillable = ['ip_address', 'reason', 'risk_level', 'starts_at', 'ends_at', 'is_active', 'created_by', 'login_failure_reset_event_id', 'login_request_reset_id', 'rule_code', 'escalation_level'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function scopeEffective(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
