<?php

namespace App\Models;

class AiUsage extends TenantModel
{
    protected $table = 'ai_usages';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['units' => 'float', 'cost' => 'float', 'created_at' => 'datetime'];
    }
}
