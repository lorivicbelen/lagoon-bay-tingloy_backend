<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingRoom extends Model
{
    protected $fillable = ['booking_id', 'room_id', 'pax', 'with_aircon', 'rate_per_night', 'amount'];

    protected function casts(): array
    {
        return [
            'pax' => 'integer',
            'with_aircon' => 'boolean',
            'rate_per_night' => 'integer',
            'amount' => 'integer',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
