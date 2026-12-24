<?php

namespace App\Models;

class AiService extends TenantModel
{
    protected $attributes = ['enabled' => true];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'rate' => 'float', 'enabled' => 'boolean', 'checked_at' => 'datetime'];
    }

    /** Without a key the sandbox writer answers instead of a real model. */
    public function isLive(): bool
    {
        return $this->enabled && filled($this->api_key);
    }
}
