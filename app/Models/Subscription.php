<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What an agency pays TravelSetu. Not to be confused with Invoice, which is
 * what a traveller pays the agency.
 */
class Subscription extends TenantModel
{
    protected $attributes = ['status' => 'trialing', 'cycle' => 'monthly', 'cancel_at_period_end' => false];

    protected function casts(): array
    {
        return [
            'amount' => 'float', 'current_period_start' => 'datetime', 'current_period_end' => 'datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }
}
