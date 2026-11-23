<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventSeat extends Model
{
    protected $fillable = [
        'event_id', 'ticket_category_id', 'section_label', 'row_label', 'zone_label', 'seat_label',
        'status', 'hold_token', 'hold_expires_at', 'order_id', 'ticket_id',
    ];

    protected function casts(): array
    {
        return ['hold_expires_at' => 'datetime'];
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function category()
    {
        return $this->belongsTo(TicketCategory::class, 'ticket_category_id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }
}
