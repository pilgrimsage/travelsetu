<?php

namespace App\Services\Messaging\Email;

/**
 * The words of an email, the way a person would read them aloud: no layout,
 * and without the older mails that every mail program puts underneath.
 */
final class MailText
{
    /** Mail programs break a line when the next word would pass this column. */
    private const WRAPS_AT = 76;

    /** Everything that was written, older mails included. */
    public static function whole(?string $text, ?string $html): string
    {
        $words = trim((string) $text) !== '' ? self::unwrap(self::tidy((string) $text)) : self::tidy(self::plain((string) $html));

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $words));
    }

    /** Only the new words on top. */
    public static function answer(string $whole, ?string $subject = null): string
    {
        // Someone who forwards a mail wants us to read what is underneath.
        if (preg_match('/^\s*(fwd?|wg|tr|i)\s*:/i', (string) $subject)) {
            return $whole;
        }

        $lines = explode("\n", $whole);
        foreach (array_keys($lines) as $i) {
            if (preg_match('/^[\s-]*(forwarded message|begin forwarded message)/i', $lines[$i])) {
                break;
            }
            if (! self::startsOlderMail($lines, $i)) {
                continue;
            }
            // Some people write their answers between our lines. Then all of it matters.
            if (self::isAnsweredInside(array_slice($lines, $i + 1))) {
                break;
            }
            $new = trim(implode("\n", array_slice($lines, 0, $i)));

            return $new !== '' ? $new : $whole;
        }

        return $whole;
    }

    /** @param  array<int, string>  $lines */
    private static function startsOlderMail(array $lines, int $i): bool
    {
        $line = trim($lines[$i]);
        if ($line === '') {
            return false;
        }
        // Outlook: "-----Original Message-----", or a "From: ... Sent: ... To: ... Subject: ..." block.
        if (preg_match('/^-{2,}\s*original message\s*-{2,}$/i', $line)) {
            return true;
        }
        $next = implode("\n", array_slice($lines, $i, 7));
        if (preg_match('/^\*?(from|von|de|da)\s*:\*?\s*\S/i', $line) && preg_match('/^\*?(sent|date|gesendet|envoyé|fecha|data|inviato)\s*:/imu', $next) && preg_match('/^\*?(subject|betreff|objet|asunto|assunto|oggetto)\s*:/imu', $next)) {
            return true;
        }
        // Gmail, Apple Mail, Yahoo: "On Wed, 10 Feb 2027 at 10:00, DASU Holidays <hello@…> wrote:"
        foreach ([1, 2, 3] as $length) {
            $parts = array_map(trim(...), array_slice($lines, $i, $length));
            if (in_array('', $parts, true)) {
                break;
            }
            $joined = implode(' ', $parts);
            if (preg_match('/^on\s.{6,300}\swrote\s*:$/iu', $joined)) {
                return true;
            }
            // The same line in any other language: a year or an address, then a colon, then the ">" lines.
            $after = ltrim(implode("\n", array_slice($lines, $i + $length, 3)));
            if (str_ends_with($joined, ':') && str_starts_with($after, '>') && preg_match('/\b20\d\d\b|\S+@\S+/', $joined)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, string>  $lines  What comes below "... wrote:" */
    private static function isAnsweredInside(array $lines): bool
    {
        $quoted = array_keys(array_filter($lines, fn (string $line) => str_starts_with(ltrim($line), '>')));
        if ($quoted === []) {
            return false;
        }
        $inside = array_filter(array_slice($lines, $quoted[0], end($quoted) - $quoted[0]), fn (string $line) => trim($line) !== '' && ! str_starts_with(ltrim($line), '>'));

        return $inside !== [];
    }

    private static function plain(string $html): string
    {
        $html = (string) preg_replace(['~<!--.*?-->~s', '~<(head|style|script|title)\b[^>]*>.*?</\1\s*>~is', '~\s+~u'], ['', '', ' '], $html);
        $html = (string) preg_replace(['~<li\b[^>]*>~i', '~<br\s*/?>|</(p|div|tr|li|h[1-6]|table|ul|ol|blockquote)\s*>|<hr\b[^>]*>~i', '~</t[dh]\s*>~i'], ["\n- ", "\n", ' '], $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function tidy(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        // Invisible characters that newsletters and phones leave behind.
        $text = (string) preg_replace(['/\r\n?/', '/[\x{00A0}\x{202F}\t]/u', '/[\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{00AD}\x00-\x08\x0B-\x1F]/u'], ["\n", ' ', ''], $text);

        return implode("\n", array_map(fn (string $line) => rtrim((string) preg_replace('/(?<=\S) {2,}/', ' ', $line)), explode("\n", $text)));
    }

    /** Put sentences back together that the mail program broke into lines. */
    private static function unwrap(string $text): string
    {
        $lines = explode("\n", $text);
        $out = [array_shift($lines)];
        $before = $out[0];
        foreach ($lines as $line) {
            $isWrapped = mb_strlen($before) >= 50 && $line !== '' && ! preg_match('/^\s*([>*•-]|\d+[.)])/u', $line) && ! str_starts_with(ltrim($before), '>')
                && mb_strlen($before) + 1 + mb_strlen(strtok($line, ' ')) > self::WRAPS_AT;
            $isWrapped ? $out[count($out) - 1] .= ' '.ltrim($line) : $out[] = $line;
            $before = $line;
        }

        return implode("\n", $out);
    }
}
