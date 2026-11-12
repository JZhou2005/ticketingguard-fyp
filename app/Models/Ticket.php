<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use HasUuids;

    protected $fillable = ['order_item_id', 'user_id', 'verification_hash', 'status', 'issued_at', 'redeemed_at'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'redeemed_at' => 'datetime'];
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
