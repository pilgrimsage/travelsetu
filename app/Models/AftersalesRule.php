<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AftersalesRule extends TenantModel
{
    protected $attributes = ['enabled' => false, 'type' => 'auto'];

    protected function casts(): array
    {
        return [
            'trigger' => 'array', 'enabled' => 'boolean', 'last_run_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function outreach(): HasMany
    {
        return $this->hasMany(Outreach::class);
    }
}
