<?php

namespace App\Models;

use App\Enums\TripStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A booked journey. It exists from the moment the traveller confirms, but only
 * joins the Bookings list once the advance is paid.
 */
class Trip extends TenantModel
{
    use SoftDeletes;

    protected $attributes = [
        'status' => 'awaiting_advance', 'destination_type' => 'domestic', 'adults' => 2, 'children' => 0, 'wants' => '{}',
        'document_rules' => '{}', 'checklist' => '{}', 'emergency_contacts' => '[]', 'profit_mode' => 'package',
        'portal_code_attempts' => 0, 'currency' => 'INR', 'collects_tcs' => false,
    ];

    protected $hidden = ['portal_code_hash'];

    protected function casts(): array
    {
        return [
            'status' => TripStatus::class, 'starts_on' => 'date', 'ends_on' => 'date', 'total' => 'float', 'wants' => 'array',
            'document_rules' => 'array', 'checklist' => 'array', 'emergency_contacts' => 'array', 'package_cost' => 'float',
            'package_sell' => 'float', 'portal_code_expires_at' => 'datetime', 'itinerary_signed_at' => 'datetime',
            'pack_approved_at' => 'datetime', 'pack_sent_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'collects_tcs' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $trip) => $trip->portal_token ??= Str::random(40));
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function itineraryVersion(): BelongsTo
    {
        return $this->belongsTo(ItineraryVersion::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TripItem::class)->orderBy('sort')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(TripFile::class);
    }

    public function travellers(): HasMany
    {
        return $this->hasMany(Traveller::class)->orderByDesc('is_lead')->orderBy('sort')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TravellerDocument::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->orderBy('entered_on')->orderBy('id');
    }

    public function profitLines(): HasMany
    {
        return $this->hasMany(ProfitLine::class)->orderBy('sort')->orderBy('id');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(Paper::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class)->latestOfMany();
    }

    public function noteList(): MorphMany
    {
        return $this->morphMany(Note::class, 'subject');
    }

    public function scopeBooked(Builder $query): void
    {
        $query->whereIn('trips.status', TripStatus::bookedValues());
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('trips.status', TripStatus::activeValues());
    }

    public function people(): int
    {
        return $this->adults + $this->children;
    }

    public function nights(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on);
    }

    public function durationLabel(): string
    {
        return $this->nights().'N / '.($this->nights() + 1).'D';
    }
}
