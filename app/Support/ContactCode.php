<?php

namespace App\Support;

/**
 * Contact details the way ad platforms compare them: tidied up, then turned
 * into a SHA-256 code. A name or number itself never leaves TravelSetu.
 *
 * Google: https://support.google.com/google-ads/answer/10589050
 * Meta: https://developers.facebook.com/documentation/ads-commerce/marketing-api/audiences/guides/custom-audiences
 */
final class ContactCode
{
    public static function email(?string $email, bool $forGoogle = false): string
    {
        $email = mb_strtolower(preg_replace('/\s+/', '', (string) $email));
        if (! str_contains($email, '@')) {
            return '';
        }
        [$name, $host] = explode('@', $email, 2);

        // Gmail ignores dots, and Google wants them gone.
        return self::code($forGoogle && in_array($host, ['gmail.com', 'googlemail.com'], true) ? str_replace('.', '', $name).'@'.$host : $email);
    }

    /** @param ?string $digits As in phone_norm: with the country code, without a plus */
    public static function phone(?string $digits, bool $forGoogle = false): string
    {
        return self::code($digits ? ($forGoogle ? '+' : '').$digits : '');
    }

    public static function name(string $part): string
    {
        return self::code(preg_replace('/[^\p{L}]+/u', '', mb_strtolower($part)));
    }

    private static function code(string $text): string
    {
        return $text === '' ? '' : hash('sha256', $text);
    }
}
