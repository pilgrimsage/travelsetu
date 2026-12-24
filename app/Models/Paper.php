<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/**
 * An issued voucher, proforma or tax invoice. Its figures are frozen in
 * "snapshot", so a reprint is always the same paper.
 */
class Paper extends TenantModel
{
    protected function casts(): array
    {
        return ['amount' => 'float', 'snapshot' => 'array', 'issued_on' => 'date', 'voided_at' => 'datetime'];
    }

    /** The traveller's PAN as it is printed. It is the one secret in the snapshot, so it is stored encrypted. */
    public function pan(): ?string
    {
        $pan = $this->snapshot['customer']['pan'] ?? null;

        return $pan === null ? null : Crypt::decryptString($pan);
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
