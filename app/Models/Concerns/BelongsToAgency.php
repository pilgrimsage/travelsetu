<?php

namespace App\Models\Concerns;

use App\Models\Agency;
use App\Models\TenantModel;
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
            } elseif ($model instanceof TenantModel && ! $context->isSystem()) {
                throw new LogicException('Select an agency before creating a record.');
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('agency_id') && $model->getOriginal('agency_id') !== null) {
                throw new LogicException('A record cannot move to another agency.');
            }
        });
    }

    // Eloquent instance writes use a query without global scopes, even for quiet saves.
    protected function setKeysForSaveQuery($query)
    {
        $context = app(TenantContext::class);
        $id = $context->id();
        $query = parent::setKeysForSaveQuery($query);
        if ($this->isDirty('agency_id')) {
            throw new LogicException('A record cannot move to another agency.');
        }
        if ($id === null) {
            if ($this instanceof TenantModel && ! $context->isSystem()) {
                throw new LogicException('Select an agency before changing a record.');
            }

            return $query;
        }

        $original = $this->getRawOriginal();
        if (array_key_exists('agency_id', $original) && (int) $original['agency_id'] !== $id) {
            throw new LogicException('This record belongs to a different agency.');
        }

        // A projection may omit agency_id. Always check it in the write itself.
        return $query->where($this->qualifyColumn('agency_id'), $id);
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
