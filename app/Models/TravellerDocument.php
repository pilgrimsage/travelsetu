<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An identity paper. The number is encrypted and only its last four characters
 * are kept in the open for screens and search.
 */
class TravellerDocument extends TenantModel
{
    protected $attributes = ['status' => 'missing', 'size' => 0, 'from_traveller' => false];

    protected $hidden = ['number', 'path'];

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class, 'number' => 'encrypted', 'expires_on' => 'date', 'verified_at' => 'datetime',
            'from_traveller' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $document) {
            if ($document->isDirty('number')) {
                $document->number_last4 = $document->number ? mb_substr($document->number, -4) : null;
            }
        });
    }

    public function traveller(): BelongsTo
    {
        return $this->belongsTo(Traveller::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** We hold a usable copy, checked or not. */
    public function isInHand(): bool
    {
        return in_array($this->status, ['received', 'verified'], true);
    }
}
