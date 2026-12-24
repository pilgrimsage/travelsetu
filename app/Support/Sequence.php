<?php

namespace App\Support;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Hands out the next number in a series, for example the next invoice number.
 * One statement does the work, so two requests can never get the same number.
 */
final class Sequence
{
    public static function next(string $key, string $period = '', int $startAt = 1): int
    {
        $agencyId = app(TenantContext::class)->agencyOrFail()->id;

        $row = DB::selectOne(
            'insert into number_sequences (agency_id, key, period, value) values (?, ?, ?, ?)
             on conflict (agency_id, key, period) do update set value = number_sequences.value + 1
             returning value',
            [$agencyId, $key, $period, $startAt],
        );

        return (int) $row->value;
    }

    /** DASU-2026-0008 style reference, counted per year. */
    public static function reference(string $key, string $label = ''): string
    {
        $agency = app(TenantContext::class)->agencyOrFail();
        $year = $agency->now()->format('Y');
        $number = str_pad((string) self::next($key, $year), 4, '0', STR_PAD_LEFT);

        return implode('-', array_filter([$agency->prefix, $label, $year, $number]));
    }

    /** Indian financial year, April to March, as 26-27. */
    public static function financialYear(): string
    {
        $now = app(TenantContext::class)->agencyOrFail()->now();
        $start = $now->month >= 4 ? $now->year : $now->year - 1;

        return substr((string) $start, 2).'-'.substr((string) ($start + 1), 2);
    }
}
