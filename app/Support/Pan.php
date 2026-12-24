<?php

namespace App\Support;

/**
 * The income tax number of a person or company in India: five letters, four
 * digits and a letter.
 */
final class Pan
{
    public const PATTERN = '/^[A-Z]{5}\d{4}[A-Z]$/';

    public const MESSAGE = 'A PAN has 10 characters, like AAAAA0000A.';

    /** Typed with spaces or small letters it is still the same number. */
    public static function clean(mixed $typed): ?string
    {
        return is_string($typed) && ($pan = strtoupper(preg_replace('/\s+/', '', $typed))) !== '' ? $pan : null;
    }

    /** A GSTIN is the state code, the PAN and three more characters. */
    public static function inGstin(?string $gstin): ?string
    {
        $pan = substr((string) $gstin, 2, 10);

        return preg_match(self::PATTERN, $pan) ? $pan : null;
    }
}
