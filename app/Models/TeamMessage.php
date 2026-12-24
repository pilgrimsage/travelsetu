<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMessage extends TenantModel
{
    protected $attributes = ['mentions' => '[]'];

    protected function casts(): array
    {
        return ['mentions' => 'array', 'approved_at' => 'datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(TeamChannel::class, 'team_channel_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
