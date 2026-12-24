<?php

namespace App\Services\Payments;

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Trips\Destinations;
use App\Support\Money;

/**
 * TCS, tax collected at source. An agency in India collects this income tax
 * from the traveller on a package abroad and pays it to the government in their
 * name. It comes on top of the price, has no GST on it and is never money of
 * the agency.
 *
 * Nothing here happens until the agency switches it on in Settings. The rates
 * are settings too, because the law changes them every few years.
 */
class Tcs
{
    /** Where the law says so. Printed next to the amount. */
    public const LAW = 'section 394 of the Income-tax Act, 2025';

    public function __construct(private readonly Tax $tax, private readonly Destinations $destinations) {}

    public function isOn(): bool
    {
        return (bool) agency()->setting('tcs.enabled');
    }

    /** Any country outside India counts, also Nepal and Bhutan where Indians need no visa. */
    public function isAbroad(?string $destination): bool
    {
        return $this->destinations->typeOf($destination) !== 'domestic';
    }

    /** Someone who gives no PAN pays the higher rate. */
    public function percentFor(?Customer $customer): float
    {
        return (float) agency()->setting($customer?->taxPan() ? 'tcs.percent' : 'tcs.percent_without_pan');
    }

    /** The TCS on a part of the trip price. */
    public function on(float $price, float $percent): float
    {
        return $percent > 0 ? Money::percent($price * $this->countedPart(), $percent) : 0.0;
    }

    /** How much of the price it is worked out on: all of it, or the price before GST. */
    public function countedPart(): float
    {
        return agency()->setting('tcs.on_price_with_gst') ? 1.0 : $this->tax->partBeforeTax();
    }

    /**
     * The TCS inside one payment. The payment that settles the invoice takes
     * what is left, so the parts always add up to the TCS on the invoice.
     */
    public function inPayment(Invoice $invoice, float $amount): float
    {
        if ($invoice->tcs <= 0) {
            return 0.0;
        }
        $before = $invoice->payments()->toBase()->selectRaw('coalesce(sum(amount), 0) as amount, coalesce(sum(tcs), 0) as tcs')->first();

        return $amount >= Money::subtract($invoice->amount, $before->amount)
            ? max(0.0, Money::subtract($invoice->tcs, $before->tcs))
            : Money::round($amount * $invoice->tcs / $invoice->amount);
    }

    /** Is a PAN still worth asking for? It lowers the rate until the first payment on the invoice. */
    public function asksPan(Invoice $invoice): bool
    {
        return $invoice->tcs > 0 && $invoice->customer !== null && $invoice->customer->taxPan() === null
            && $invoice->tcs_percent > (float) agency()->setting('tcs.percent') && $invoice->payments()->doesntExist();
    }

    /** "2%" or "2.5%" */
    public static function rate(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2), '0'), '.').'%';
    }

    /**
     * What the confirm box needs to show the sum before the booking is made.
     *
     * @return array{abroad: bool, has_pan: bool, percent: float, percent_without_pan: float, counted: float}|null null while TCS is switched off
     */
    public function offer(?string $destination, ?Customer $customer): ?array
    {
        return ! $this->isOn() ? null : [
            'abroad' => $this->isAbroad($destination), 'has_pan' => $customer?->taxPan() !== null, 'counted' => $this->countedPart(),
            'percent' => (float) agency()->setting('tcs.percent'), 'percent_without_pan' => (float) agency()->setting('tcs.percent_without_pan'),
        ];
    }

    /** What quotes and the AI say, or null when no TCS will be added. */
    public function warning(?string $destination): ?string
    {
        if (! $this->isOn() || blank($destination) || ! $this->isAbroad($destination)) {
            return null;
        }
        [$with, $without] = [(float) agency()->setting('tcs.percent'), (float) agency()->setting('tcs.percent_without_pan')];

        return 'TCS of '.self::rate($with).($without > $with ? ' ('.self::rate($without).' without a PAN)' : '').'. It is income tax that is added on the invoice for trips abroad.';
    }
}
