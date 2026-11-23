<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'item_id', 'item_name', 'unit_price', 'quantity', 'selected_seats', 'selected_locations', 'seat_fee_total', 'subtotal'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2', 'selected_seats' => 'array', 'selected_locations' => 'array',
            'seat_fee_total' => 'decimal:2', 'subtotal' => 'decimal:2',
        ];
    }

    public function order() { return $this->belongsTo(Order::class); }
    public function item() { return $this->belongsTo(Item::class); }
    public function tickets() { return $this->hasMany(Ticket::class); }
}
