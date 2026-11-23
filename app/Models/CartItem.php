<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['user_id', 'item_id', 'quantity', 'selected_seats', 'selected_locations', 'seat_mode', 'seat_section'];

    protected function casts(): array
    {
        return ['selected_seats' => 'array', 'selected_locations' => 'array'];
    }

    public function item() { return $this->belongsTo(Item::class); }
    public function user() { return $this->belongsTo(User::class); }
}
