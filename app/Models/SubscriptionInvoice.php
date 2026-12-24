<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionInvoice extends TenantModel
{
    protected $attributes = ['status' => 'due', 'credit' => 0, 'tax_percent' => 0, 'tax' => 0];

    protected function casts(): array
    {
        return [
            'amount' => 'float', 'credit' => 'float', 'tax_percent' => 'float', 'tax' => 'float', 'period_start' => 'date', 'period_end' => 'date', 'due_on' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    /** The price of the plan, before unused days are taken off. */
    public function price(): float
    {
        return Money::sum([$this->amount, $this->credit]);
    }

    /** What the agency pays, with tax. */
    public function total(): float
    {
        return Money::sum([$this->amount, $this->tax]);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
