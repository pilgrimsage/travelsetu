<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One line of a lead's timeline. Once locked it is evidence for a dispute, and
 * a database trigger refuses any later change.
 */
class LeadEvent extends TenantModel
{
    protected $attributes = ['is_agreed' => false, 'meta' => '{}'];

    protected function casts(): array
    {
        return ['is_agreed' => 'boolean', 'locked_at' => 'datetime', 'happened_at' => 'datetime', 'meta' => 'array'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
