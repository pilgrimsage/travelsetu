<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ItineraryVersion extends TenantModel
{
    protected $attributes = [
        'status' => 'draft', 'options' => '{}', 'adults' => 2, 'children' => 0, 'discount_value' => 0,
        'show_original_price' => false, 'views' => 0,
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array', 'options' => 'array', 'base_price' => 'float', 'supplier_cost' => 'float',
            'discount_value' => 'float', 'show_original_price' => 'boolean', 'price_per_person' => 'float', 'total' => 'float',
            'valid_until' => 'date', 'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $version) => $version->token ??= Str::random(40));
    }

    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    public function priceItem(): BelongsTo
    {
        return $this->belongsTo(PriceItem::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function people(): int
    {
        return $this->adults + $this->children;
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function isExpired(): bool
    {
        return $this->approved_at === null && $this->valid_until !== null && $this->valid_until->isBefore(agency()->today());
    }
}
