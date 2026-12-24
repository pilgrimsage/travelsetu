<?php

namespace App\Services\Itineraries;

use App\Models\ItineraryVersion;
use App\Models\PriceItem;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Prices an itinerary from the approved price list and works out discounts.
 */
class ItineraryPricing
{
    /** Approved package prices for a place, the best fit first. */
    public function options(?string $destination, ?int $nights, ?string $hotelCategory = null, ?CarbonInterface $date = null): Collection
    {
        if (! $destination) {
            return collect();
        }

        $words = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($destination)) ?: [], fn ($word) => mb_strlen($word) > 3);

        return PriceItem::query()
            ->where('status', 'approved')->where('category', 'package')
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', agency()->today()))
            ->get()
            ->filter(function (PriceItem $item) use ($words) {
                $text = mb_strtolower($item->destination.' '.$item->name);

                return collect($words)->contains(fn ($word) => str_contains($text, $word));
            })
            ->sortBy([
                fn (PriceItem $a, PriceItem $b) => $this->distance($a, $nights) <=> $this->distance($b, $nights),
                fn (PriceItem $a, PriceItem $b) => $this->fitsDate($b, $date) <=> $this->fitsDate($a, $date),
                fn (PriceItem $a, PriceItem $b) => ($b->hotel_category === $hotelCategory) <=> ($a->hotel_category === $hotelCategory),
            ])
            ->values();
    }

    /** The approved price for exactly this many nights, or null. Never guesses. */
    public function bestFor(?string $destination, ?int $nights, ?string $hotelCategory = null, ?CarbonInterface $date = null): ?PriceItem
    {
        return $this->options($destination, $nights, $hotelCategory, $date)
            ->first(fn (PriceItem $item) => $item->nights === $nights && ($date === null || $this->fitsDate($item, $date)));
    }

    /** Fill in the price per person and the total from the base and discount. */
    public function apply(ItineraryVersion $version): void
    {
        if (! $version->base_price) {
            $version->price_per_person = null;
            $version->total = null;

            return;
        }

        $off = $version->discount_type === 'percent'
            ? Money::percent($version->base_price, min(100, $version->discount_value), whole: true)
            : (float) $version->discount_value;

        $version->price_per_person = max(0, Money::subtract($version->base_price, $off));
        $version->total = Money::round($version->price_per_person * $version->people());
    }

    /** How much would be lost on the whole group, or 0. */
    public function lossOn(ItineraryVersion $version): float
    {
        if (! $version->supplier_cost || ! $version->price_per_person) {
            return 0;
        }

        return max(0, Money::round(($version->supplier_cost - $version->price_per_person) * $version->people()));
    }

    private function distance(PriceItem $item, ?int $nights): int
    {
        return $nights === null || $item->nights === null ? 99 : abs($item->nights - $nights);
    }

    private function fitsDate(PriceItem $item, ?CarbonInterface $date): bool
    {
        return $date === null || (($item->valid_from === null || $item->valid_from->lte($date)) && ($item->valid_to === null || $item->valid_to->gte($date)));
    }
}
