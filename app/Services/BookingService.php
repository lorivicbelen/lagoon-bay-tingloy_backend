<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All price math and double-booking checks live here so the website can never decide the price.
 */
class BookingService
{
    /** Price of one room for one night. */
    public function roomRate(int $pax, bool $withAircon): int
    {
        $s = Setting::all_values();

        if ($pax <= (int) $s['base_pax']) {
            return (int) ($withAircon ? $s['base_rate_aircon'] : $s['base_rate_fan']);
        }

        return $pax * (int) ($withAircon ? $s['per_pax_aircon'] : $s['per_pax_fan']);
    }

    /**
     * Build a full quote from validated input.
     *
     * @param  array{check_in:string, check_out:string, rooms:array, activities?:array}  $data
     */
    public function quote(array $data): array
    {
        $checkIn = CarbonImmutable::parse($data['check_in'])->startOfDay();
        $checkOut = CarbonImmutable::parse($data['check_out'])->startOfDay();
        $nights = (int) $checkIn->diffInDays($checkOut);

        $roomIds = collect($data['rooms'])->pluck('room_id');
        if ($roomIds->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['rooms' => 'The same room was selected twice.']);
        }

        $rooms = Room::where('is_active', true)->whereIn('id', $roomIds)->get()->keyBy('id');
        $roomLines = [];
        $totalPax = 0;

        foreach ($data['rooms'] as $i => $line) {
            $room = $rooms->get($line['room_id']);
            if (! $room) {
                throw ValidationException::withMessages(["rooms.$i.room_id" => 'This room is not available.']);
            }
            $pax = (int) $line['pax'];
            if ($pax > $room->max_pax) {
                throw ValidationException::withMessages(["rooms.$i.pax" => "{$room->name} fits up to {$room->max_pax} pax only."]);
            }
            $withAircon = (bool) ($line['with_aircon'] ?? false);
            $rate = $this->roomRate($pax, $withAircon);
            $totalPax += $pax;

            $roomLines[] = [
                'room_id' => $room->id,
                'room_name' => $room->name,
                'pax' => $pax,
                'with_aircon' => $withAircon,
                'rate_per_night' => $rate,
                'amount' => $rate * $nights,
            ];
        }

        $activityLines = [];
        $activityInput = collect($data['activities'] ?? [])->filter(fn ($a) => (int) ($a['pax'] ?? 0) > 0);
        $activities = Activity::where('is_active', true)->whereIn('id', $activityInput->pluck('activity_id'))->get()->keyBy('id');

        foreach ($activityInput->values() as $i => $line) {
            $activity = $activities->get($line['activity_id']);
            if (! $activity) {
                throw ValidationException::withMessages(["activities.$i.activity_id" => 'This activity is not available.']);
            }
            $pax = (int) $line['pax'];
            if ($pax > $totalPax) {
                throw ValidationException::withMessages(["activities.$i.pax" => "{$activity->name}: you only have {$totalPax} guests."]);
            }
            $activityLines[] = [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'pax' => $pax,
                'price_per_pax' => $activity->price_per_pax,
                'amount' => $activity->price_per_pax * $pax,
            ];
        }

        $roomsTotal = array_sum(array_column($roomLines, 'amount'));
        $activitiesTotal = array_sum(array_column($activityLines, 'amount'));
        $total = $roomsTotal + $activitiesTotal;
        $downpayment = (int) ceil($total * (int) Setting::get('downpayment_percent') / 100);

        return [
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'nights' => $nights,
            'total_pax' => $totalPax,
            'rooms' => $roomLines,
            'activities' => $activityLines,
            'rooms_total' => $roomsTotal,
            'activities_total' => $activitiesTotal,
            'total' => $total,
            'downpayment' => $downpayment,
            'balance' => $total - $downpayment,
        ];
    }

    /** IDs of rooms already taken for the stay. */
    public function bookedRoomIds(string $checkIn, string $checkOut, ?int $ignoreBookingId = null): array
    {
        return Room::bookedBetween($checkIn, $checkOut, $ignoreBookingId)->pluck('id')->all();
    }

    /** Create a pending booking. Locks the rooms so two guests cannot grab the same room at once. */
    public function create(array $data): Booking
    {
        return DB::transaction(function () use ($data) {
            $quote = $this->quote($data);
            $roomIds = array_column($quote['rooms'], 'room_id');

            Room::whereIn('id', $roomIds)->lockForUpdate()->get();

            $taken = array_intersect($roomIds, $this->bookedRoomIds($quote['check_in'], $quote['check_out']));
            if ($taken) {
                $names = collect($quote['rooms'])->whereIn('room_id', $taken)->pluck('room_name')->join(', ');
                throw ValidationException::withMessages(['rooms' => "Already booked for these dates: {$names}. Please choose another room or date."]);
            }

            $booking = Booking::create([
                'reference' => Booking::generateReference(),
                'guest_name' => $data['guest_name'],
                'guest_phone' => $data['guest_phone'],
                'guest_email' => $data['guest_email'] ?? null,
                'guest_notes' => $data['guest_notes'] ?? null,
                'check_in' => $quote['check_in'],
                'check_out' => $quote['check_out'],
                'nights' => $quote['nights'],
                'rooms_total' => $quote['rooms_total'],
                'activities_total' => $quote['activities_total'],
                'total' => $quote['total'],
                'downpayment' => $quote['downpayment'],
                'status' => Booking::STATUS_PENDING,
            ]);

            foreach ($quote['rooms'] as $line) {
                $booking->rooms()->create(collect($line)->except('room_name')->all());
            }
            foreach ($quote['activities'] as $line) {
                $booking->activities()->create(collect($line)->except('activity_name')->all());
            }

            return $booking->load('rooms.room', 'activities.activity');
        });
    }
}
