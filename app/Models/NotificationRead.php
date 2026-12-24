<?php

namespace App\Models;

class NotificationRead extends TenantModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
