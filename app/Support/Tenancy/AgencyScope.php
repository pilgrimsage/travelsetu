<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class AgencyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $agencyId = app(TenantContext::class)->id();

        if ($agencyId !== null) {
            $builder->where($model->qualifyColumn('agency_id'), $agencyId);
        }
        // With no agency set, row-level security returns nothing on its own.
    }
}
