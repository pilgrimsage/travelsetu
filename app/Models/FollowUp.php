<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One rung of the follow-up ladder for one lead. See
 * App\Services\Leads\FollowUpLadder.
 */
class FollowUp extends TenantModel
{
    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
