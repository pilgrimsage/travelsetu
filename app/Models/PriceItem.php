<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A price the agency has set. Only approved items may be quoted by people or
 * AI.
 */
class PriceItem extends TenantModel
{
    protected $attributes = ['status' => 'draft', 'unit' => 'person'];

    protected function casts(): array
    {
        return [
            'price' => 'float', 'supplier_cost' => 'float', 'valid_from' => 'date', 'valid_to' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
