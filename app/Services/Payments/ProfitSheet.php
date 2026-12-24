<?php

namespace App\Services\Payments;

use App\Models\Trip;
use App\Support\Money;

/**
 * What the agency keeps from a trip. Two ways of working:
 *
 *   package  one cost and one selling price for the whole trip
 *   items    a cost and a selling price for each supplier line
 */
class ProfitSheet
{
    /** @return array{mode: string, lines: array<int, array<string, mixed>>, cost: float, sell: float, extras: float, refunds: float, keep: float, margin: ?float, has_cost: bool} */
    public function for(Trip $trip): array
    {
        $trip->loadMissing(['items', 'profitLines', 'ledgerEntries']);
        $lines = [];

        if ($trip->profit_mode === 'items') {
            foreach ($trip->items->where('status', '<>', 'cancelled') as $item) {
                $lines[] = ['key' => "item-{$item->id}", 'label' => $item->name, 'cost' => $item->cost, 'sell' => $item->sell, 'source' => 'booking'];
            }
            foreach ($trip->profitLines->where('is_hidden', false) as $line) {
                $lines[] = ['key' => "line-{$line->id}", 'id' => $line->id, 'label' => $line->label, 'cost' => $line->cost, 'sell' => $line->sell, 'source' => $line->source];
            }
            $cost = Money::sum(array_column($lines, 'cost'));
            $sell = Money::sum(array_column($lines, 'sell'));
        } else {
            $cost = $trip->package_cost ?? Money::sum($trip->items->where('status', '<>', 'cancelled')->pluck('cost'));
            $sell = $trip->package_sell ?? $trip->total;
        }

        $extras = Money::sum($trip->ledgerEntries->where('direction', 'debit')->where('tag', '<>', 'paid_back')->pluck('amount'));
        $refunds = Money::sum($trip->ledgerEntries->where('direction', 'credit')->pluck('amount'));
        $keep = Money::subtract(Money::sum([$sell, $extras]), $cost, $refunds);

        return [
            'mode' => $trip->profit_mode, 'lines' => $lines, 'cost' => $cost, 'sell' => $sell, 'extras' => $extras, 'refunds' => $refunds,
            'keep' => $keep, 'margin' => $sell > 0 ? round($keep / $sell * 100, 1) : null, 'has_cost' => $cost > 0,
        ];
    }
}
