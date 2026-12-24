<?php

namespace App\Models\Concerns;

/**
 * Moments are stored in UTC, whatever zone they arrive in. Eloquent on its own
 * would write 11:00 in Kolkata as 11:00, which is five and a half hours late.
 * Plain dates stay the day they are.
 */
trait KeepsTimeInUtc
{
    public function setAttribute($key, $value)
    {
        $isMoment = $value !== null && $this->isDateAttribute($key) && ! in_array($this->getCasts()[$key] ?? null, ['date', 'immutable_date'], true);

        return parent::setAttribute($key, $isMoment ? $this->asDateTime($value)->utc() : $value);
    }
}
