<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The plan written for one lead. Every change after sending makes a new
 * version, so what the traveller saw is never lost.
 */
class Itinerary extends TenantModel
{
    use SoftDeletes;

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ItineraryTemplate::class, 'template_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ItineraryVersion::class);
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(ItineraryVersion::class)->ofMany('number', 'max');
    }

    /** The newest version the traveller has received. */
    public function latestSent(): HasOne
    {
        return $this->hasOne(ItineraryVersion::class)->ofMany(['number' => 'max'], fn ($query) => $query->whereNotNull('sent_at'));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
