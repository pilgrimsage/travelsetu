<?php

namespace App\Models;

use App\Enums\TripItemKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something a supplier has to deliver: a hotel, a car, a permit.
 */
class TripItem extends TenantModel
{
    protected $attributes = ['status' => 'pending', 'details' => '{}', 'cost' => 0, 'sell' => 0, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'kind' => TripItemKind::class, 'cost' => 'float', 'sell' => 'float', 'details' => 'array',
            'requested_at' => 'datetime', 'confirmed_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TripFile::class);
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    public function happensOn(): ?CarbonImmutable
    {
        $value = $this->details[$this->kind->dateField()] ?? null;

        return $value ? CarbonImmutable::parse($value) : null;
    }
}
