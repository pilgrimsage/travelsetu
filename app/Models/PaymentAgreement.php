<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the traveller agreed to before paying. Saved before any money moves and
 * never edited.
 */
class PaymentAgreement extends TenantModel
{
    protected $attributes = ['device' => '{}'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'terms' => 'array', 'device' => 'array', 'agreed_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(TermsVersion::class);
    }
}
