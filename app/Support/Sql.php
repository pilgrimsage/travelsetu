<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Sql
{
    // Convert local boundaries in PHP so shared hosts need no MySQL time-zone tables.
    public static function leadPeriod(CarbonImmutable $start, int $count, int $days): string
    {
        $sql = 'case ';
        for ($i = 0; $i < $count; $i++) {
            $end = $start->addDays($days);
            $sql .= "when leads.created_at < '".$end->utc()->toDateTimeString()."' then '".$start->toDateString()."' ";
            $start = $end;
        }

        return $sql.'end';
    }

    public static function replyMinutes(): string
    {
        return 'avg(timestampdiff(second, created_at, first_replied_at) / 60)';
    }

    /** Only application-defined columns and enum values are used for sorting. */
    public static function rank(string $expression, array $values): string
    {
        $sql = "case ($expression) ";
        foreach ($values as $position => $value) {
            $sql .= 'when '.DB::connection()->getPdo()->quote($value)." then $position ";
        }

        return $sql.'else 99 end';
    }
}
