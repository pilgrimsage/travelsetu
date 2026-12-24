<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfitLine extends TenantModel
{
    protected $attributes = ['is_hidden' => false, 'source' => 'manual'];

    protected function casts(): array
    {
        return ['cost' => 'float', 'sell' => 'float', 'is_hidden' => 'boolean'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(TripItem::class, 'trip_item_id');
    }
}
