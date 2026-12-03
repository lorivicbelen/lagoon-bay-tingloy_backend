<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@lagoonbay.test')],
            ['name' => 'Owner', 'password' => env('ADMIN_PASSWORD', 'lagoonbay123')],
        );

        $rooms = [
            ['name' => 'Room 1', 'has_private_cr' => true],
            ['name' => 'Room 2', 'has_private_cr' => true],
            ['name' => 'Room 3', 'has_private_cr' => false],
            ['name' => 'Room 4', 'has_private_cr' => false],
        ];
        foreach ($rooms as $i => $room) {
            Room::firstOrCreate(['name' => $room['name']], [
                ...$room,
                'description' => $room['has_private_cr']
                    ? 'Beachfront room with its own CR. Aircon available as an add-on.'
                    : 'Beachfront room. Uses the shared bathroom. Aircon available as an add-on.',
                'max_pax' => 4,
                'sort_order' => $i + 1,
            ]);
        }

        Activity::firstOrCreate(['name' => 'Snorkeling'], [
            'description' => 'Explore the coral reefs around Tingloy. Ask us about gear.',
            'price_per_pax' => 500,
            'sort_order' => 1,
        ]);
        Activity::firstOrCreate(['name' => 'Island Hopping'], [
            'description' => 'Boat tour around Tingloy: Masasa Beach, Lagoon, Rock Formation and more.',
            'price_per_pax' => 1000,
            'sort_order' => 2,
        ]);

        // Save the defaults so the admin sees them in the settings page.
        Setting::setMany(array_merge(Setting::DEFAULTS, Setting::query()->pluck('value', 'key')->all()));
    }
}
