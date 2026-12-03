<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    protected $fillable = ['name', 'description', 'max_pax', 'has_private_cr', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'max_pax' => 'integer',
            'has_private_cr' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function bookingRooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class);
    }

    /**
     * Rooms that already have an active (pending/confirmed) booking overlapping the given stay.
     * A stay is [check_in, check_out) — checking out on the same day someone checks in is fine.
     */
    public function scopeBookedBetween(Builder $query, string $checkIn, string $checkOut, ?int $ignoreBookingId = null): Builder
    {
        return $query->whereHas('bookingRooms.booking', function (Builder $q) use ($checkIn, $checkOut, $ignoreBookingId) {
            $q->whereIn('status', Booking::ACTIVE_STATUSES)
                ->where('check_in', '<', $checkOut)
                ->where('check_out', '>', $checkIn)
                ->when($ignoreBookingId, fn ($q) => $q->where('bookings.id', '!=', $ignoreBookingId));
        });
    }
}
