<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamChannelMember extends TenantModel
{
    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(TeamChannel::class, 'team_channel_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
