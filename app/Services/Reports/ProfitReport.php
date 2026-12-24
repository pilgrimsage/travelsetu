<?php

namespace App\Services\Reports;

use App\Models\Trip;
use App\Services\Payments\ProfitSheet;
use App\Support\DateRange;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Profit and loss by departure month. A trip counts only when it has both a
 * cost and a selling price: without a cost it would look like pure profit.
 */
class ProfitReport
{
    public function __construct(private readonly ProfitSheet $sheet) {}

    public function build(DateRange $range): array
    {
        $trips = $range->onDate(Trip::query()->with(['customer', 'items', 'profitLines', 'ledgerEntries'])->booked(), 'starts_on')->orderBy('starts_on')->get();
        $rows = $trips->map(function (Trip $trip) {
            $profit = $this->sheet->for($trip);

            return [
                'id' => $trip->id, 'customer' => $trip->customer->name, 'title' => $trip->title, 'starts_on' => $trip->starts_on->toDateString(), 'month' => $trip->starts_on->format('Y-m'),
                'sell' => $profit['sell'], 'cost' => $profit['cost'], 'extras' => $profit['extras'], 'refunds' => $profit['refunds'], 'keep' => $profit['keep'], 'margin' => $profit['margin'],
                'is_priced' => $profit['has_cost'] && $profit['sell'] > 0,
            ];
        });
        $priced = $rows->where('is_priced', true);

        return [
            'total' => $this->add($priced) + ['unpriced' => $rows->count() - $priced->count()],
            'months' => $priced->groupBy('month')->map(fn (Collection $group, string $month) => ['month' => $month] + $this->add($group))->values()->all(),
            'trips' => $priced->concat($rows->where('is_priced', false))->values()->all(),
        ];
    }

    private function add(Collection $rows): array
    {
        $sum = fn (string $key) => Money::sum($rows->pluck($key));

        return ['trips' => $rows->count(), 'sell' => $sum('sell'), 'cost' => $sum('cost'), 'extras' => $sum('extras'), 'refunds' => $sum('refunds'), 'keep' => $sum('keep'),
            'margin' => $sum('sell') > 0 ? round($sum('keep') / $sum('sell') * 100, 1) : null];
    }
}
