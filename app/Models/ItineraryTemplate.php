<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A ready-made trip plan. "master" plans are the agency's own library, "copy"
 * plans are saved variations with a nickname and category.
 */
class ItineraryTemplate extends TenantModel
{
    use SoftDeletes;

    protected $attributes = ['kind' => 'master', 'design' => 'journal', 'is_admin_only' => false, 'is_ready_made' => false, 'is_favourite' => false];

    protected function casts(): array
    {
        return ['content' => 'array', 'is_admin_only' => 'boolean', 'is_ready_made' => 'boolean', 'is_favourite' => 'boolean'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeMasters(Builder $query): void
    {
        $query->where('kind', 'master');
    }

    public function durationLabel(): string
    {
        return "{$this->nights}N / ".($this->nights + 1).'D';
    }
}
