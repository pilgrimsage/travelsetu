<?php

namespace App\Models\Concerns;

use App\Models\Agency;
use App\Support\Tenancy\AgencyScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Add to every model whose table has an agency_id. Reads are limited to the
 * current agency and new rows get its id.
 */
trait BelongsToAgency
{
    public static function bootBelongsToAgency(): void
    {
        static::addGlobalScope(new AgencyScope);

        static::creating(function ($model) {
            $context = app(TenantContext::class);

            if ($context->id() !== null) {
                $model->agency_id = $context->id();
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('agency_id') && $model->getOriginal('agency_id') !== null) {
                throw new LogicException('A record cannot move to another agency.');
            }
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
