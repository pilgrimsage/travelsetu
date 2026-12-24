<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentLink extends TenantModel
{
    protected $attributes = ['status' => 'created'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'expires_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
