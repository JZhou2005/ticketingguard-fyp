<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_item_id', 'user_id', 'verification_hash', 'seat_label', 'allocation_type', 'section_label',
        'row_label', 'zone_label', 'seat_fee', 'risk_score', 'risk_level', 'status', 'issued_at', 'redeemed_at',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'redeemed_at' => 'datetime', 'seat_fee' => 'decimal:2', 'risk_score' => 'integer'];
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function locationSummary(): string
    {
        if ($this->section_label || $this->row_label || $this->seat_label) {
            return 'Section '.($this->section_label ?: '—').' · Row '.($this->row_label ?: '—').' · Seat '.($this->seat_label ?: '—');
        }
        if ($this->allocation_type === 'standing') {
            return 'Standing area: '.($this->zone_label ?: 'zone not configured');
        }
        if ($this->allocation_type === 'general_admission') {
            return 'General admission area: '.($this->zone_label ?: 'zone not configured');
        }
        return 'Reserved seating area — verified section and seat not configured';
    }
}
