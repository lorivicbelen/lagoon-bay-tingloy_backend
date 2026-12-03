<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingRules;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(Booking::STATUSES)],
            'search' => ['nullable', 'string', 'max:100'],
            'when' => ['nullable', Rule::in(['upcoming', 'past', 'all'])],
        ]);

        $when = $data['when'] ?? 'upcoming';

        $bookings = Booking::with('rooms.room:id,name', 'activities.activity:id,name')
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('reference', 'like', "%$s%")
                ->orWhere('guest_name', 'like', "%$s%")
                ->orWhere('guest_phone', 'like', "%$s%")))
            ->when($when === 'upcoming', fn ($q) => $q->where('check_out', '>=', today()->toDateString())->orderBy('check_in'))
            ->when($when === 'past', fn ($q) => $q->where('check_out', '<', today()->toDateString())->orderByDesc('check_in'))
            ->when($when === 'all', fn ($q) => $q->orderByDesc('check_in'))
            ->paginate(20);

        return response()->json($bookings);
    }

    public function show(Booking $booking): JsonResponse
    {
        return response()->json($booking->load('rooms.room', 'activities.activity'));
    }

    /** Walk-in / Messenger bookings entered by the owner. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...BookingRules::stay(),
            ...BookingRules::guest(),
            'check_in' => ['required', 'date_format:Y-m-d'], // admin may encode past dates
            'status' => ['nullable', Rule::in([Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($msg = BookingRules::maxNights($data)) {
            throw ValidationException::withMessages(['check_out' => $msg]);
        }

        $booking = $this->bookings->create($data);
        $status = $data['status'] ?? Booking::STATUS_CONFIRMED;
        $booking->update([
            'status' => $status,
            'admin_notes' => $data['admin_notes'] ?? null,
            'confirmed_at' => $status === Booking::STATUS_CONFIRMED ? now() : null,
        ]);

        return response()->json($booking->fresh()->load('rooms.room', 'activities.activity'), 201);
    }

    public function update(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(Booking::STATUSES)],
            'admin_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (isset($data['status']) && $data['status'] !== $booking->status) {
            $reactivating = in_array($data['status'], Booking::ACTIVE_STATUSES)
                && ! in_array($booking->status, Booking::ACTIVE_STATUSES);

            if ($reactivating) {
                $roomIds = $booking->rooms->pluck('room_id')->all();
                $taken = array_intersect($roomIds, $this->bookings->bookedRoomIds(
                    $booking->check_in->toDateString(), $booking->check_out->toDateString(), $booking->id
                ));
                if ($taken) {
                    throw ValidationException::withMessages(['status' => 'Cannot reactivate: some rooms are now booked by another guest.']);
                }
            }

            $data['confirmed_at'] = $data['status'] === Booking::STATUS_CONFIRMED ? now() : $booking->confirmed_at;
            $data['cancelled_at'] = $data['status'] === Booking::STATUS_CANCELLED ? now() : null;
        }

        $booking->update($data);

        return response()->json($booking->fresh()->load('rooms.room', 'activities.activity'));
    }

    public function paymentProof(Booking $booking): StreamedResponse
    {
        abort_unless($booking->payment_proof_path && Storage::disk('local')->exists($booking->payment_proof_path), 404);

        return Storage::disk('local')->response($booking->payment_proof_path);
    }

    /** Room occupancy for a month: used by the admin calendar. */
    public function calendar(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $start = \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay();
        $end = $start->addMonth();

        $bookings = Booking::with('rooms:id,booking_id,room_id,pax,with_aircon')
            ->whereIn('status', Booking::ACTIVE_STATUSES)
            ->where('check_in', '<', $end->toDateString())
            ->where('check_out', '>', $start->toDateString())
            ->orderBy('check_in')
            ->get(['id', 'reference', 'guest_name', 'check_in', 'check_out', 'status']);

        return response()->json(['bookings' => $bookings]);
    }

    public function dashboard(): JsonResponse
    {
        $today = today()->toDateString();
        $active = fn () => Booking::whereIn('status', Booking::ACTIVE_STATUSES);

        return response()->json([
            'pending' => Booking::where('status', Booking::STATUS_PENDING)->count(),
            'pending_with_proof' => Booking::where('status', Booking::STATUS_PENDING)->whereNotNull('payment_proof_path')->count(),
            'arrivals_today' => $active()->where('check_in', $today)->with('rooms.room:id,name')->get(),
            'departures_today' => $active()->where('check_out', $today)->with('rooms.room:id,name')->get(),
            'in_house' => $active()->where('check_in', '<=', $today)->where('check_out', '>', $today)->count(),
            'month_revenue' => Booking::whereIn('status', ['confirmed', 'completed'])
                ->whereBetween('check_in', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])
                ->sum('total'),
        ]);
    }
}
