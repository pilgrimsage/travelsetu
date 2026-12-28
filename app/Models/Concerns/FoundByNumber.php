<?php

namespace App\Models\Concerns;

/**
 * Reject nonnumeric route IDs before MySQL can coerce them to numbers.
 */
trait FoundByNumber
{
    public function resolveRouteBinding($value, $field = null)
    {
        $isNumber = ctype_digit((string) $value) && strlen((string) $value) <= 18;

        return $field === null && ! $isNumber ? null : parent::resolveRouteBinding($value, $field);
    }
}
