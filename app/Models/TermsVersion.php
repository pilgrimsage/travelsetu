<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TermsVersion extends TenantModel
{
    protected function casts(): array
    {
        return ['lines' => 'array'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
