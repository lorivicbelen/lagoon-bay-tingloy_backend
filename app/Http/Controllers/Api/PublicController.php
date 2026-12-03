<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingRules;
use App\Models\Activity;
use App\Models\Room;
use App\Models\Setting;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    /** Everything the website needs to render: settings, rooms, activities. */
    public function info(): JsonResponse
    {
        return response()->json([
            'settings' => Setting::all_values(),
            'rooms' => Room::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
            'activities' => Activity::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    /** Which rooms are free for the given dates. */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ]);

        $booked = $this->bookings->bookedRoomIds($data['check_in'], $data['check_out']);

        return response()->json([
            'rooms' => Room::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Room $room) => [...$room->toArray(), 'available' => ! in_array($room->id, $booked)]),
        ]);
    }

    /** Price breakdown for a planned booking (nothing is saved). */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate(BookingRules::stay());
        if ($msg = BookingRules::maxNights($data)) {
            throw ValidationException::withMessages(['check_out' => $msg]);
        }

        return response()->json($this->bookings->quote($data));
    }
}
