<?php

namespace App\Support;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Hands out the next number in a series, for example the next invoice number.
 * The database serializes concurrent requests for the same counter.
 */
final class Sequence
{
    public static function next(string $key, string $period = '', int $startAt = 1): int
    {
        $agencyId = app(TenantContext::class)->agencyOrFail()->id;

        if (DB::getDriverName() === 'mysql') {
            return DB::transaction(function () use ($agencyId, $key, $period, $startAt) {
                DB::statement('insert into number_sequences (agency_id, `key`, period, value) values (?, ?, ?, ?)
                    on duplicate key update value = value + 1', [$agencyId, $key, $period, $startAt]);

                return (int) DB::table('number_sequences')->where('agency_id', $agencyId)
                    ->where(compact('key', 'period'))->lockForUpdate()->value('value');
            });
        }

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
