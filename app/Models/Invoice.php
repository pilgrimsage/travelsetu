<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One payment a traveller owes: the advance, the balance or an extra.
 */
class Invoice extends TenantModel
{
    protected $attributes = ['status' => 'draft', 'reminders' => '[]', 'currency' => 'INR', 'tcs' => 0, 'tcs_percent' => 0];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class, 'amount' => 'float', 'due_on' => 'date', 'sent_at' => 'datetime',
            'paid_at' => 'datetime', 'reminders' => 'array', 'tcs' => 'float', 'tcs_percent' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $invoice) => $invoice->token ??= Str::random(40));
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(PaymentLink::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(PaymentAgreement::class);
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->whereIn('invoices.status', [InvoiceStatus::Draft->value, InvoiceStatus::Sent->value]);
    }

    /** What is for the trip itself, without the TCS that is passed on to the government. */
    public function price(): float
    {
        return Money::subtract($this->amount, $this->tcs);
    }

    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::Paid;
    }

    public function isOverdue(): bool
    {
        return $this->status === InvoiceStatus::Sent && $this->due_on !== null && $this->due_on->isBefore(agency()->today());
    }

    /** draft, sent, overdue, paid or cancelled: what people see. */
    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'overdue' : $this->status->value;
    }
}
