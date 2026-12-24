<?php

namespace App\Models;

use App\Support\Pan;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person the agency talks to. Created with their first enquiry and kept for
 * every later one, so trips, payments and reviews build up in one place.
 */
class Customer extends TenantModel
{
    use SoftDeletes;

    protected $attributes = ['labels' => '[]', 'preferences' => '{}'];

    protected $hidden = ['pan'];

    protected function casts(): array
    {
        return [
            'born_on' => 'date', 'married_on' => 'date', 'labels' => 'array', 'preferences' => 'array',
            'marketing_paused_at' => 'datetime', 'last_contacted_at' => 'datetime', 'pan' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $customer) {
            $customer->phone_norm = Phone::normalise($customer->phone);
            $customer->email = $customer->email ? mb_strtolower(trim($customer->email)) : null;
        });
    }

    /** The PAN for tax papers. A company that gave its GSTIN already gave its PAN. */
    public function taxPan(): ?string
    {
        return $this->pan ?? Pan::inGstin($this->gstin);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public function outreach(): HasMany
    {
        return $this->hasMany(Outreach::class);
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_id');
    }

    public function noteList(): MorphMany
    {
        return $this->morphMany(Note::class, 'subject');
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0];
    }
}
