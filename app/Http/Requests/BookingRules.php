<?php

namespace App\Http\Requests;

/** Validation rules shared by quote, guest booking and admin booking. */
class BookingRules
{
    public static function stay(): array
    {
        return [
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in', 'before_or_equal:'.now()->addYear()->toDateString()],
            'rooms' => ['required', 'array', 'min:1', 'max:10'],
            'rooms.*.room_id' => ['required', 'integer'],
            'rooms.*.pax' => ['required', 'integer', 'min:1', 'max:20'],
            'rooms.*.with_aircon' => ['boolean'],
            'activities' => ['nullable', 'array', 'max:10'],
            'activities.*.activity_id' => ['required', 'integer'],
            'activities.*.pax' => ['required', 'integer', 'min:0', 'max:50'],
        ];
    }

    public static function guest(): array
    {
        return [
            'guest_name' => ['required', 'string', 'max:120'],
            'guest_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{7,30}$/'],
            'guest_email' => ['nullable', 'email', 'max:150'],
            'guest_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function maxNights(array $data): ?string
    {
        if (empty($data['check_in']) || empty($data['check_out'])) {
            return null;
        }
        $nights = (new \DateTime($data['check_in']))->diff(new \DateTime($data['check_out']))->days;

        return $nights > 30 ? 'Maximum stay is 30 nights. Please message us for longer stays.' : null;
    }
}
