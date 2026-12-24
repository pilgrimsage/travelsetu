<?php

namespace App\Services\Calendar;

use Carbon\CarbonImmutable;

/**
 * Public holidays and festivals for the calendar overlay, from
 * config/holidays.php.
 */
class Holidays
{
    /** @return array<string, string> code => name */
    public static function countries(): array
    {
        return array_map(fn (array $country) => $country['name'], config('holidays'));
    }

    /**
     * @return array<int, array{date: string, until: string, name: string, kind: string, note: string, sure: bool, country: string}>
     */
    public static function between(CarbonImmutable $from, CarbonImmutable $to, string $country): array
    {
        $list = config("holidays.{$country}");
        if ($list === null) {
            return [];
        }

        $days = $list['dated'];
        for ($year = $from->year; $year <= $to->year; $year++) {
            foreach ($list['every_year'] as $day) {
                $days[] = ['on' => "{$year}-{$day['on']}", 'to' => "{$year}-".($day['to'] ?? $day['on'])] + $day;
            }
        }

        return collect($days)
            ->map(fn (array $day) => ['date' => $day['on'], 'until' => $day['to'] ?? $day['on'], 'name' => $day['name'], 'kind' => $day['kind'], 'note' => $day['note'], 'sure' => $day['sure'] ?? true, 'country' => $country])
            ->filter(fn (array $day) => $day['until'] >= $from->toDateString() && $day['date'] <= $to->toDateString())
            ->sortBy('date')->values()->all();
    }
}
