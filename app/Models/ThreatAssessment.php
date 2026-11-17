<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ThreatAssessment extends Model
{
    protected $fillable = [
        'user_id',
        'security_device_id',
        'session_hash',
        'ip_address',
        'endpoint',
        'method',
        'score',
        'risk_level',
        'recommended_action',
        'signals',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'signals' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
