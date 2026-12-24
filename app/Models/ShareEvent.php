<?php

namespace App\Models;

class ShareEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
