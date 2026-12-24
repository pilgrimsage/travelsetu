<?php

namespace App\Models;

class WebhookEvent extends TenantModel
{
    protected $attributes = ['status' => 'received'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
