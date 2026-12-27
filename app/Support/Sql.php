<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Sql
{
    public static function choose(string $mysql, string $postgres): string
    {
        return DB::getDriverName() === 'mysql' ? $mysql : $postgres;
    }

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
        return self::choose('avg(timestampdiff(second, created_at, first_replied_at) / 60)', 'avg(extract(epoch from first_replied_at - created_at) / 60)');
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
