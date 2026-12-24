<?php

namespace App\Support;

use NumberFormatter;

/**
 * Money sums are done in whole paise so that parts always add up to the total.
 * Amounts are stored as numeric(14,2) and handled as rupees everywhere else.
 */
final class Money
{
    public static function toMinor(float|int|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function fromMinor(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function round(float|int|string|null $amount): float
    {
        return self::fromMinor(self::toMinor($amount));
    }

    /** @param iterable<float|int|string|null> $amounts */
    public static function sum(iterable $amounts): float
    {
        $total = 0;
        foreach ($amounts as $amount) {
            $total += self::toMinor($amount);
        }

        return self::fromMinor($total);
    }

    public static function subtract(float|int|string|null $from, float|int|string|null ...$amounts): float
    {
        $total = self::toMinor($from);
        foreach ($amounts as $amount) {
            $total -= self::toMinor($amount);
        }

        return self::fromMinor($total);
    }

    /** A percentage of an amount, rounded to whole rupees when $whole is true. */
    public static function percent(float|int|string|null $amount, float $percent, bool $whole = false): float
    {
        $value = ((float) $amount) * $percent / 100;

        return $whole ? (float) round($value) : self::round($value);
    }

    public static function format(float|int|string|null $amount, string $currency = 'INR', bool $decimals = false): string
    {
        $amount = self::round($amount);
        $locale = $currency === 'INR' ? 'en_IN' : 'en_US';
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $digits = $decimals || fmod($amount, 1.0) !== 0.0 ? 2 : 0;
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $digits);
        // ICU puts a narrow space after some symbols, which PDF fonts can't draw.
        $text = $formatter->formatCurrency($amount, $currency);

        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
    }
}
