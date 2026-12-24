<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamChannel extends TenantModel
{
    protected $attributes = ['kind' => 'team'];

    public function members(): HasMany
    {
        return $this->hasMany(TeamChannelMember::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TeamMessage::class);
    }
}
