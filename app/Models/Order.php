<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = ['reference', 'user_id', 'total', 'payment_method', 'status', 'failure_reason', 'ip_address'];

    protected function casts(): array { return ['total' => 'decimal:2']; }
    public function user() { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(OrderItem::class); }
}
