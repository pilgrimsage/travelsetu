<?php

namespace App\Support\Tenancy;

use App\Models\TenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class AgencyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);
        $agencyId = $context->id();

        if ($agencyId !== null) {
            $builder->where($model->qualifyColumn('agency_id'), $agencyId);
        } elseif ($model instanceof TenantModel && ! $context->isSystem()) {
            // User lookups for sign-in must still work before agency selection.
            $builder->whereRaw('1 = 0');
        }
    }
}
