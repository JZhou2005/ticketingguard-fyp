<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketCategory extends Model
{
    protected $fillable = [
        'event_id', 'name', 'purchase_limit', 'seat_selection_fee', 'seat_rows', 'seats_per_row',
        'layout_verified', 'seat_sections', 'allocation_zone',
    ];

    protected function casts(): array
    {
        return [
            'seat_selection_fee' => 'decimal:2',
            'layout_verified' => 'boolean',
            'seat_sections' => 'array',
        ];
    }

    /**
     * Show only features the demo actually provides. Organizers can supply
     * contractual extras later; this prototype must not promise them.
     */
    public function displayInclusions(): array
    {
        $name = strtolower($this->name);
        $inclusions = [str_contains($name, 'vip')
            ? 'Admission to this VIP ticket category'
            : 'Admission to this event category'];

        if (str_contains($name, 'standing') || str_contains($name, 'pit')) {
            $inclusions[] = 'Standing-area tier; no individual seat assigned';
        } elseif (str_contains($name, 'reserved') || str_contains($name, 'seating') || str_contains($name, 'upper tier')) {
            $inclusions[] = 'Reserved seat selection or automatic assignment is available';
        } elseif (str_contains($name, 'general admission')) {
            $inclusions[] = 'General-admission tier; no individual seat assigned';
        }

        $inclusions[] = 'One digital QR e-ticket per purchased ticket';
        $inclusions[] = 'Ticket available in My tickets after checkout';
        return $inclusions;
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function item()
    {
        return $this->hasOne(Item::class);
    }
}
