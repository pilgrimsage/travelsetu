<?php

namespace App\Support;

/**
 * Phone numbers arrive typed in many ways. Matching and sending use digits
 * with the country code and nothing else, which is also what WhatsApp expects.
 */
final class Phone
{
    public static function normalise(?string $phone, string $defaultCountryCode = '91'): ?string
    {
        if ($phone === null) {
            return null;
        }

        $hasPlus = str_starts_with(trim($phone), '+') || str_starts_with(trim($phone), '00');
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with(trim($phone), '00')) {
            $digits = substr($digits, 2);
        }

        if (! $hasPlus) {
            $digits = ltrim($digits, '0');
            if (strlen($digits) === 10) {
                $digits = $defaultCountryCode.$digits;
            }
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }
}
