<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Traveller extends TenantModel
{
    protected $attributes = ['is_lead' => false, 'sort' => 0];

    protected function casts(): array
    {
        return ['born_on' => 'date', 'is_lead' => 'boolean'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TravellerDocument::class);
    }
}
