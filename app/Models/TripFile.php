<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripFile extends TenantModel
{
    protected $attributes = ['for_traveller' => true, 'category' => 'other'];

    protected function casts(): array
    {
        return ['for_traveller' => 'boolean'];
    }

    /** The name people see when they download it. */
    public function fileName(): string
    {
        $extension = pathinfo($this->path, PATHINFO_EXTENSION);

        return str_ends_with(mb_strtolower($this->name), ".{$extension}") ? $this->name : "{$this->name}.{$extension}";
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(TripItem::class, 'trip_item_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
