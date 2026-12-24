<?php

use App\Models\Agency;
use App\Support\Tenancy\TenantContext;

if (! function_exists('agency')) {
    /** The agency this request, job or command is working for. */
    function agency(): Agency
    {
        return app(TenantContext::class)->agencyOrFail();
    }
}
