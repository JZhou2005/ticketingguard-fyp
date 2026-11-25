<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $fillable = ['venue_id', 'title', 'description', 'image_url', 'starts_at', 'ends_at', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function venue()
    {
        return $this->belongsTo(Venue::class);
    }

    public function ticketCategories()
    {
        return $this->hasMany(TicketCategory::class);
    }

    public function dateRangeLabel(): string
    {
        if (! $this->ends_at || $this->starts_at->isSameDay($this->ends_at)) {
            return $this->starts_at->format('d M Y');
        }

        if ($this->starts_at->year === $this->ends_at->year) {
            return $this->starts_at->format('d M').' – '.$this->ends_at->format('d M Y');
        }

        return $this->starts_at->format('d M Y').' – '.$this->ends_at->format('d M Y');
    }

    public function scheduleLabel(): string
    {
        return $this->dateRangeLabel().' · '.$this->starts_at->format('H:i');
    }
}
