<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Simple key/value settings editable by the admin (prices, GCash details, house rules...).
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** Defaults used when a key has not been saved yet. Also defines which keys exist. */
    public const DEFAULTS = [
        // Pricing (per room, per night)
        'base_pax' => '2',            // up to this many pax = flat room rate
        'base_rate_fan' => '1500',    // flat rate, no aircon
        'base_rate_aircon' => '2000', // flat rate, with aircon
        'per_pax_fan' => '500',       // above base_pax: per pax, no aircon
        'per_pax_aircon' => '700',    // above base_pax: per pax, with aircon
        'downpayment_percent' => '50',

        // Stay
        'check_in_time' => '14:00',
        'check_out_time' => '12:00',

        // Payment / contact
        'gcash_name' => 'Lagoon Bay Transient House',
        'gcash_number' => '0917 000 0000',
        'contact_phone' => '0917 000 0000',
        'facebook_url' => '',

        // Text shown to guests
        'house_rules' => "Check-in is 2:00 PM and check-out is 12:00 noon.\nThe downpayment is non-refundable if you cancel.\nTake care of the rooms and everything inside. Guests pay for anything they break or lose.\nAircon may only be turned on if aircon was included in your booking.\nThe kitchen and bathrooms are shared: please clean up after using them.\nKeep noise down from 10:00 PM to 6:00 AM.\nNo smoking inside the rooms.\nBring home or properly dispose of your trash. Keep the beach clean.\nThe environmental fee is paid separately at the Tingloy pier.\nThe owner is not responsible for lost valuables.",
    ];

    public static function all_values(): array
    {
        return Cache::rememberForever('settings', function () {
            $saved = static::query()->pluck('value', 'key')->all();

            return array_merge(static::DEFAULTS, array_intersect_key($saved, static::DEFAULTS));
        });
    }

    public static function get(string $key): ?string
    {
        return static::all_values()[$key] ?? null;
    }

    public static function setMany(array $values): void
    {
        foreach (array_intersect_key($values, static::DEFAULTS) as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('settings');
    }
}
