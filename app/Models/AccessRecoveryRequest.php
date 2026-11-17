<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AccessRecoveryRequest extends Model
{
    protected $fillable = [
        'blacklisted_ip_id', 'security_block_id', 'security_device_id', 'ip_address', 'contact_email', 'message', 'reviewed_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function blacklistedIp()
    {
        return $this->belongsTo(BlacklistedIp::class);
    }

    public function securityBlock()
    {
        return $this->belongsTo(SecurityBlock::class);
    }

    public function scopeActionable(Builder $query): Builder
    {
        return $query->whereNull('resolved_at')
            ->where(function (Builder $query): void {
                $query->whereHas('blacklistedIp', fn (Builder $blocks) => $blocks->effective())
                    ->orWhereHas('securityBlock', fn (Builder $blocks) => $blocks->effective());
            });
    }

    public function scopeUnreviewed(Builder $query): Builder
    {
        return $query->actionable()->whereNull('reviewed_at');
    }
}
