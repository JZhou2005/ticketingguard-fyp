<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = ['reference', 'user_id', 'total', 'payment_method', 'status', 'failure_reason', 'ip_address', 'threat_assessment_id', 'risk_score', 'risk_level', 'risk_action', 'risk_signals'];

    protected function casts(): array { return ['total' => 'decimal:2', 'risk_score' => 'integer', 'risk_signals' => 'array']; }
    public function user() { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(OrderItem::class); }
    public function threatAssessment() { return $this->belongsTo(ThreatAssessment::class); }
}
