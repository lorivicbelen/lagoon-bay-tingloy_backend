<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';     // waiting for downpayment / admin check

    public const STATUS_CONFIRMED = 'confirmed'; // downpayment verified

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_COMPLETED = 'completed'; // guest has checked out

    public const STATUSES = ['pending', 'confirmed', 'cancelled', 'completed'];

    /** Statuses that block the room for other guests. */
    public const ACTIVE_STATUSES = ['pending', 'confirmed'];

    protected $fillable = [
        'reference', 'guest_name', 'guest_phone', 'guest_email', 'check_in', 'check_out', 'nights',
        'rooms_total', 'activities_total', 'total', 'downpayment', 'status',
        'payment_proof_path', 'payment_proof_uploaded_at', 'guest_notes', 'admin_notes',
        'confirmed_at', 'cancelled_at',
    ];

    protected $hidden = ['payment_proof_path'];

    protected $appends = ['has_payment_proof', 'balance'];

    protected function casts(): array
    {
        return [
            'check_in' => 'date:Y-m-d',
            'check_out' => 'date:Y-m-d',
            'nights' => 'integer',
            'rooms_total' => 'integer',
            'activities_total' => 'integer',
            'total' => 'integer',
            'downpayment' => 'integer',
            'payment_proof_uploaded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(BookingActivity::class);
    }

    public function getHasPaymentProofAttribute(): bool
    {
        return ! empty($this->payment_proof_path);
    }

    public function getBalanceAttribute(): int
    {
        return $this->total - $this->downpayment;
    }

    public static function generateReference(): string
    {
        do {
            // No 0/O/1/I so guests can read it out loud without mistakes.
            $ref = 'LB-'.substr(str_shuffle(str_repeat('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 3)), 0, 6);
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }

    /** Compare phone numbers by digits only, ignoring +63 / 0 prefixes and spaces. */
    public function phoneMatches(string $phone): bool
    {
        $norm = fn (string $p) => Str::substr(preg_replace('/\D/', '', $p), -10);

        return $norm($phone) !== '' && $norm($phone) === $norm($this->guest_phone);
    }
}
