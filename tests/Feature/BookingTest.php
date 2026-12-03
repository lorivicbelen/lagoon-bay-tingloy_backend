<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'check_in' => now()->addDays(7)->toDateString(),
            'check_out' => now()->addDays(9)->toDateString(),
            'rooms' => [['room_id' => Room::first()->id, 'pax' => 2, 'with_aircon' => false]],
            'activities' => [],
            'guest_name' => 'Juan Dela Cruz',
            'guest_phone' => '0917 123 4567',
        ], $overrides);
    }

    public function test_room_rates_follow_the_owner_rules(): void
    {
        $svc = app(BookingService::class);

        $this->assertSame(1500, $svc->roomRate(1, false));
        $this->assertSame(1500, $svc->roomRate(2, false));
        $this->assertSame(2000, $svc->roomRate(2, true));
        $this->assertSame(1500, $svc->roomRate(3, false)); // 3 x 500
        $this->assertSame(2100, $svc->roomRate(3, true));  // 3 x 700
        $this->assertSame(2000, $svc->roomRate(4, false)); // 4 x 500
        $this->assertSame(2800, $svc->roomRate(4, true));  // 4 x 700
    }

    public function test_quote_includes_nights_activities_and_downpayment(): void
    {
        $rooms = Room::orderBy('id')->get();
        $res = $this->postJson('/api/quote', $this->payload([
            'rooms' => [
                ['room_id' => $rooms[0]->id, 'pax' => 4, 'with_aircon' => true],  // 2800/night
                ['room_id' => $rooms[1]->id, 'pax' => 2, 'with_aircon' => false], // 1500/night
            ],
            'activities' => [['activity_id' => Activity::where('name', 'Island Hopping')->value('id'), 'pax' => 6]], // 6 x 1000
        ]))->assertOk();

        $res->assertJson([
            'nights' => 2,
            'rooms_total' => (2800 + 1500) * 2,
            'activities_total' => 6000,
            'total' => 8600 + 6000,
            'downpayment' => 7300,
        ]);
    }

    public function test_cannot_exceed_room_capacity(): void
    {
        $this->postJson('/api/quote', $this->payload([
            'rooms' => [['room_id' => Room::first()->id, 'pax' => 5]],
        ]))->assertJsonValidationErrors('rooms.0.pax');
    }

    public function test_overlapping_booking_is_rejected_but_back_to_back_is_allowed(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();

        // Overlaps by one night
        $this->postJson('/api/bookings', $this->payload([
            'check_in' => now()->addDays(8)->toDateString(),
            'check_out' => now()->addDays(10)->toDateString(),
        ]))->assertJsonValidationErrors('rooms');

        // Checks in on the day the first guest checks out
        $this->postJson('/api/bookings', $this->payload([
            'check_in' => now()->addDays(9)->toDateString(),
            'check_out' => now()->addDays(10)->toDateString(),
        ]))->assertCreated();
    }

    public function test_cancelled_booking_frees_the_room(): void
    {
        $ref = $this->postJson('/api/bookings', $this->payload())->json('reference');
        Booking::where('reference', $ref)->update(['status' => 'cancelled']);

        $this->getJson('/api/availability?check_in='.now()->addDays(7)->toDateString().'&check_out='.now()->addDays(8)->toDateString())
            ->assertJsonPath('rooms.0.available', true);

        $this->postJson('/api/bookings', $this->payload())->assertCreated();
    }

    public function test_guest_lookup_requires_matching_phone_and_can_upload_proof(): void
    {
        Storage::fake('local');
        $ref = $this->postJson('/api/bookings', $this->payload())->json('reference');

        $this->getJson("/api/bookings/$ref?phone=09999999999")->assertNotFound();
        $this->getJson("/api/bookings/$ref?phone=%2B63 917 123 4567")->assertOk()->assertJsonPath('status', 'pending');

        $this->post("/api/bookings/$ref/payment-proof", [
            'phone' => '09171234567',
            'proof' => UploadedFile::fake()->image('gcash.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('has_payment_proof', true);
    }

    public function test_admin_routes_need_login_and_admin_can_confirm(): void
    {
        $ref = $this->postJson('/api/bookings', $this->payload())->json('reference');
        $booking = Booking::where('reference', $ref)->first();

        $this->getJson('/api/admin/bookings')->assertUnauthorized();

        $token = $this->postJson('/api/admin/login', [
            'email' => 'admin@lagoonbay.test', 'password' => 'lagoonbay123',
        ])->assertOk()->json('token');

        $this->withToken($token)->patchJson("/api/admin/bookings/{$booking->id}", ['status' => 'confirmed'])
            ->assertOk()->assertJsonPath('status', 'confirmed');
    }

    public function test_admin_cannot_reactivate_cancelled_booking_if_room_was_taken(): void
    {
        $ref = $this->postJson('/api/bookings', $this->payload())->json('reference');
        $first = Booking::where('reference', $ref)->first();
        $first->update(['status' => 'cancelled']);
        $this->postJson('/api/bookings', $this->payload(['guest_name' => 'Other']))->assertCreated();

        $this->actingAs(User::first(), 'sanctum')
            ->patchJson("/api/admin/bookings/{$first->id}", ['status' => 'pending'])
            ->assertJsonValidationErrors('status');
    }
}
