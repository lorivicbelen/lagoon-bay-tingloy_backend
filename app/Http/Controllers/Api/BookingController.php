<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingRules;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Guest-facing booking endpoints. Guests prove ownership with reference + phone number. */
class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([...BookingRules::stay(), ...BookingRules::guest()]);
        if ($msg = BookingRules::maxNights($data)) {
            throw ValidationException::withMessages(['check_out' => $msg]);
        }

        $booking = $this->bookings->create($data);

        return response()->json($this->present($booking), 201);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        return response()->json($this->present($this->findForGuest($request, $reference)));
    }

    /** Guest uploads a screenshot of the GCash downpayment. */
    public function uploadProof(Request $request, string $reference): JsonResponse
    {
        $booking = $this->findForGuest($request, $reference);

        if ($booking->status !== Booking::STATUS_PENDING) {
            throw ValidationException::withMessages(['proof' => 'This booking is already '.$booking->status.'.']);
        }

        $request->validate(['proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        if ($booking->payment_proof_path) {
            Storage::disk('local')->delete($booking->payment_proof_path);
        }

        $booking->update([
            'payment_proof_path' => $request->file('proof')->store('payment-proofs', 'local'),
            'payment_proof_uploaded_at' => now(),
        ]);

        return response()->json($this->present($booking->fresh()));
    }

    private function findForGuest(Request $request, string $reference): Booking
    {
        $request->validate(['phone' => ['required', 'string', 'max:30']]);

        $booking = Booking::with('rooms.room', 'activities.activity')
            ->where('reference', strtoupper(trim($reference)))
            ->first();

        // Same error for "wrong reference" and "wrong phone" so nobody can guess references.
        if (! $booking || ! $booking->phoneMatches($request->input('phone'))) {
            abort(404, 'Booking not found. Please check your reference number and phone number.');
        }

        return $booking;
    }

    private function present(Booking $booking): array
    {
        $booking->loadMissing('rooms.room', 'activities.activity');

        return [
            ...$booking->only([
                'reference', 'guest_name', 'check_in', 'check_out', 'nights', 'rooms_total',
                'activities_total', 'total', 'downpayment', 'balance', 'status', 'has_payment_proof', 'created_at',
            ]),
            'check_in' => $booking->check_in->toDateString(),
            'check_out' => $booking->check_out->toDateString(),
            'rooms' => $booking->rooms->map(fn ($r) => [
                'room_name' => $r->room?->name, 'pax' => $r->pax, 'with_aircon' => $r->with_aircon,
                'rate_per_night' => $r->rate_per_night, 'amount' => $r->amount,
            ]),
            'activities' => $booking->activities->map(fn ($a) => [
                'activity_name' => $a->activity?->name, 'pax' => $a->pax,
                'price_per_pax' => $a->price_per_pax, 'amount' => $a->amount,
            ]),
        ];
    }
}
