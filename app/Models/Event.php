<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $fillable = ['venue_id', 'title', 'description', 'image_url', 'starts_at', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }

    public function venue()
    {
        return $this->belongsTo(Venue::class);
    }

    public function ticketCategories()
    {
        return $this->hasMany(TicketCategory::class);
    }
}
