<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SecurityChallenge extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'threat_assessment_id', 'session_hash', 'ip_address', 'purpose',
        'challenge_type', 'target_x', 'target_y', 'nonce_hash', 'attempts',
        'telemetry', 'expires_at', 'completed_at', 'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'telemetry' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function assessment()
    {
        return $this->belongsTo(ThreatAssessment::class, 'threat_assessment_id');
    }
}
