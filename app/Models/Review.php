<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Review extends TenantModel
{
    protected $attributes = ['source' => 'link', 'is_private' => false, 'reply_status' => 'none'];

    protected function casts(): array
    {
        return [
            'would_recommend' => 'boolean', 'is_private' => 'boolean', 'replied_at' => 'datetime',
            'requested_at' => 'datetime', 'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $review) => $review->token ??= Str::random(40));
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    public function scopeSubmitted(Builder $query): void
    {
        $query->whereNotNull('submitted_at');
    }
}
