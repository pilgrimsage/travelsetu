<?php

namespace App\Services\Payments;

use App\Models\Customer;
use App\Support\Money;

/**
 * GST on a tour package. Within the agency's own state the tax is split into
 * CGST and SGST, for any other state it is IGST. Travellers abroad and unknown
 * states are treated as the agency's own state; an accountant should confirm
 * the treatment for each agency.
 */
class Tax
{
    /** What the traveller pays for a quote, with GST added when prices are kept without it. */
    public function payable(float $quote): float
    {
        $settings = agency()->setting('tax');

        return $settings['enabled'] && ! $settings['prices_include_tax']
            ? Money::sum([$quote, Money::percent($quote, (float) $settings['gst_percent'])])
            : Money::round($quote);
    }

    /**
     * Take an amount the traveller pays apart into price and tax.
     *
     * @return array{total: float, taxable: float, tax: float, lines: array<int, array{label: string, percent: float, amount: float}>, sac: ?string, place_of_supply: ?string}
     */
    public function split(float $amount, ?Customer $customer = null): array
    {
        $settings = agency()->setting('tax');
        $percent = (float) $settings['gst_percent'];

        if (! $settings['enabled'] || $percent <= 0) {
            return ['total' => $amount, 'taxable' => $amount, 'tax' => 0.0, 'lines' => [], 'sac' => null, 'place_of_supply' => null];
        }

        $taxable = Money::round($amount / (1 + $percent / 100));
        $tax = Money::subtract($amount, $taxable);

        $home = $this->state(agency()->state);
        $supply = $this->state($customer?->state) ?? $home;

        if ($supply === $home) {
            // Halves can differ by one paisa. The second takes the rest.
            $half = Money::round($tax / 2);
            $lines = [
                ['label' => 'CGST', 'percent' => $percent / 2, 'amount' => $half],
                ['label' => 'SGST', 'percent' => $percent / 2, 'amount' => Money::subtract($tax, $half)],
            ];
        } else {
            $lines = [['label' => 'IGST', 'percent' => $percent, 'amount' => $tax]];
        }

        return ['total' => $amount, 'taxable' => $taxable, 'tax' => $tax, 'lines' => $lines, 'sac' => $settings['sac'], 'place_of_supply' => $customer?->state ?: agency()->state];
    }

    /** How much of a price with GST is the price before it, as a part of 1. */
    public function partBeforeTax(): float
    {
        $settings = agency()->setting('tax');

        return $settings['enabled'] ? 1 / (1 + (float) $settings['gst_percent'] / 100) : 1.0;
    }

    private function state(?string $state): ?string
    {
        return $state ? preg_replace('/[^a-z]/', '', mb_strtolower($state)) : null;
    }
}
