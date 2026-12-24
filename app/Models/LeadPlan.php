<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The agency's own copy of the sales funnel for one lead, plus the do's and
 * don'ts for talking to this person.
 */
class LeadPlan extends TenantModel
{
    protected $attributes = ['rules' => '[]'];

    protected function casts(): array
    {
        return ['lanes' => 'array', 'rules' => 'array'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
