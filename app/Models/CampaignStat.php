<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignStat extends TenantModel
{
    protected $attributes = ['source' => 'manual'];

    protected function casts(): array
    {
        return ['date' => 'date', 'spend' => 'float'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
