<?php

namespace App\Models;

use App\Services\Marketing\Audiences;

/** A group of people on an ad platform. See App\Services\Ads\AdAudiences. */
class AdAudience extends TenantModel
{
    protected $attributes = ['kind' => 'people', 'status' => 'waiting', 'people' => 0, 'is_practice' => false];

    protected function casts(): array
    {
        return ['pending' => 'array', 'is_practice' => 'boolean', 'sent_at' => 'datetime'];
    }

    /** What the list is called in the ad account. */
    public function title(): string
    {
        return 'TravelSetu: '.($this->kind === 'alike' ? 'like ' : '').(Audiences::GROUPS[$this->group]['name'] ?? $this->group);
    }
}
