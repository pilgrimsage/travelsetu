<?php

namespace App\Services\Ai;

/**
 * Stops AI from quoting a price nobody approved. Any amount of money in a
 * reply must be one the agency has set or the traveller has said.
 */
class PriceGuard
{
    /**
     * @param  array<int, float>  $allowed
     * @return array<int, float> amounts in the text that are not allowed
     */
    public function unknownAmounts(string $text, array $allowed): array
    {
        $known = array_map(fn ($amount) => (int) round($amount), $allowed);

        return array_values(array_filter($this->amounts($text), fn (float $amount) => ! in_array((int) round($amount), $known, true)));
    }

    /** @return array<int, float> */
    public function amounts(string $text): array
    {
        $number = '(\d[\d,]*(?:\.\d+)?)\s*(k|thousand|lakhs?|lacs?|crores?)?';
        preg_match_all("/(?:₹|\brs\.?|\binr|\brupees?)\s*{$number}/iu", $text, $before, PREG_SET_ORDER);
        preg_match_all("/(?<![\d,.]){$number}\s*(?:₹|\brs\b|\binr\b|\brupees?\b|\/-)/iu", $text, $after, PREG_SET_ORDER);

        $amounts = array_map(function (array $match) {
            $value = (float) str_replace(',', '', $match[1]);

            return $value * match (true) {
                str_starts_with(strtolower($match[2] ?? ''), 'k'), str_starts_with(strtolower($match[2] ?? ''), 'th') => 1000,
                str_starts_with(strtolower($match[2] ?? ''), 'la') => 100000,
                str_starts_with(strtolower($match[2] ?? ''), 'cr') => 10000000,
                default => 1,
            };
        }, [...$before, ...$after]);

        return array_values(array_unique($amounts));
    }
}
