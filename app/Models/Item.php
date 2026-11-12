<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_category_id',
        'name',
        'description',
        'details',
        'purchase_notes',
        'price',
        'stock',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function ticketCategory()
    {
        return $this->belongsTo(TicketCategory::class);
    }
}
