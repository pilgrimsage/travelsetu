<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends TenantModel
{
    protected function casts(): array
    {
        return ['amount' => 'float', 'entered_on' => 'date'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
