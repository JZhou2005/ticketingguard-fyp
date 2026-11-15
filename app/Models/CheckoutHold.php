<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckoutHold extends Model
{
    protected $fillable = ['user_id', 'challenge_id', 'lines', 'status', 'expires_at'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'expires_at' => 'datetime'];
    }

    public function challenge()
    {
        return $this->belongsTo(SecurityChallenge::class, 'challenge_id');
    }
}
