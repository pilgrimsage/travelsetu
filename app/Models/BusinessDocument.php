<?php

namespace App\Models;

use Illuminate\Support\Str;

/**
 * A paper of the agency itself, such as the GST certificate. Papers marked as
 * shared may be shown to anyone who has the link, the others only to the team.
 */
class BusinessDocument extends TenantModel
{
    public const TYPES = ['gst' => 'GST certificate', 'pan' => 'PAN card', 'registration' => 'Company registration', 'membership' => 'Trade membership', 'licence' => 'Licence', 'insurance' => 'Insurance', 'other' => 'Other'];

    protected $attributes = ['is_shared' => false, 'type' => 'other'];

    protected $hidden = ['path', 'share_token'];

    protected function casts(): array
    {
        return ['is_shared' => 'boolean', 'size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $document) => $document->share_token ??= Str::random(48));
    }

    /** The name people see when they download it. */
    public function fileName(): string
    {
        $extension = pathinfo($this->path, PATHINFO_EXTENSION);

        return str_ends_with(mb_strtolower($this->name), ".{$extension}") ? $this->name : "{$this->name}.{$extension}";
    }
}
