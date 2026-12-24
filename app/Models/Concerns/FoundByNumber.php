<?php

namespace App\Models\Concerns;

/**
 * PostgreSQL refuses to compare a number with letters. Without this a mistyped
 * address such as /leads/abc would end in an error page instead of "not found".
 */
trait FoundByNumber
{
    public function resolveRouteBinding($value, $field = null)
    {
        $isNumber = ctype_digit((string) $value) && strlen((string) $value) <= 18;

        return $field === null && ! $isNumber ? null : parent::resolveRouteBinding($value, $field);
    }
}
