<?php

namespace App\Services\Ai;

use Carbon\CarbonImmutable;

/**
 * Reads trip details out of plain text without a language model. It is what
 * the sandbox writer uses, and it understands simple English and Hinglish.
 */
class TripDetails
{
    private const NUMBER_WORDS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'ek' => 1, 'do' => 2, 'teen' => 3, 'char' => 4, 'chaar' => 4, 'paanch' => 5];

    /**
     * @param  array<int, string>  $destinations  Places the agency sells
     * @return array<string, mixed> only what was found
     */
    public function read(string $text, array $destinations, CarbonImmutable $today): array
    {
        $lower = mb_strtolower($text);
        $found = [];

        foreach ($destinations as $place) {
            foreach (preg_split('/[+,\/]| and | - | — /u', $place) ?: [] as $word) {
                $word = trim(mb_strtolower($word));
                if (mb_strlen($word) > 2 && preg_match('/\b'.preg_quote($word, '/').'\b/u', $lower)) {
                    $found['destination'] ??= $place;
                }
            }
        }
        if (! isset($found['destination']) && preg_match('/\b(?:trip|tour|holiday|package|travel|go|going|visit)\s+(?:to|for)\s+([A-Z][\p{L}]+(?:\s[A-Z][\p{L}]+)?)/u', $text, $m)) {
            $found['destination'] = $m[1];
        }

        $number = '(\d{1,2}|'.implode('|', array_keys(self::NUMBER_WORDS)).')';
        if (preg_match("/\b{$number}\s*(?:adults?|people|persons?|pax|log|of us|travellers?)\b/u", $lower, $m)) {
            $found['adults'] = $this->number($m[1]);
        } elseif (preg_match('/\b(honeymoon|my wife and i|me and my wife|couple|both of us)\b/u', $lower)) {
            $found['adults'] = 2;
        }
        if (preg_match("/\b{$number}\s*(?:kids?|child(?:ren)?|bachche|infants?)\b/u", $lower, $m)) {
            $found['children'] = $this->number($m[1]);
        }
        if (preg_match('/\b(\d{1,2})\s*(?:n\b|nights?|raat)/u', $lower, $m)) {
            $found['nights'] = (int) $m[1];
        } elseif (preg_match('/\b(\d{1,2})\s*(?:d\b|days?|din)\b/u', $lower, $m)) {
            $found['nights'] = max(1, (int) $m[1] - 1);
        }
        if (preg_match('/\b([345])\s*-?\s*star\b/u', $lower, $m)) {
            $found['hotel_category'] = $m[1].' Star';
        }
        if (preg_match('/\b(honeymoon|family|group|private|solo|corporate)\b/u', $lower, $m)) {
            $found['trip_type'] = ucfirst($m[1]);
        }
        if ($date = $this->date($lower, $today)) {
            $found['travel_date'] = $date->toDateString();
        }
        if ($budget = $this->budget($lower)) {
            [$amount, $isTotal] = $budget;
            $people = ($found['adults'] ?? 0) + ($found['children'] ?? 0);
            $found['budget_per_person'] = $isTotal && $people > 0 ? round($amount / $people) : $amount;
        }

        return $found;
    }

    private function number(string $value): int
    {
        return self::NUMBER_WORDS[$value] ?? (int) $value;
    }

    private function date(string $text, CarbonImmutable $today): ?CarbonImmutable
    {
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        $name = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*';

        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match("/\b(\d{1,2})(?:st|nd|rd|th)?\s*(?:of\s*)?{$name}\b/u", $text, $m)) {
            [$day, $month] = [(int) $m[1], $months[$m[2]]];
        } elseif (preg_match("/\b{$name}\s*(\d{1,2})(?!\d)/u", $text, $m)) {
            [$day, $month] = [(int) $m[2], $months[$m[1]]];
        } elseif (preg_match("/\b(?:in|around|by|for|during|early|mid|late)\s+{$name}\b/u", $text, $m)) {
            [$day, $month] = [1, $months[$m[1]]];
        } else {
            return null;
        }

        $year = $today->year;
        if (! checkdate($month, $day, $year)) {
            return null;
        }
        $date = CarbonImmutable::create($year, $month, $day);

        return $date->lt($today) ? $date->addYear() : $date;
    }

    /** @return array{0: float, 1: bool}|null amount and whether it is for everyone */
    private function budget(string $text): ?array
    {
        if (! preg_match('/(?:budget|₹|rs\.?|inr|around|under|upto|up to)\D{0,14}(\d[\d,]*(?:\.\d+)?)\s*(k|thousand|lakhs?|lacs?|l\b)?/u', $text, $m)) {
            return null;
        }

        $amount = (float) str_replace(',', '', $m[1]);
        $unit = $m[2] ?? '';
        $amount *= match (true) {
            $unit === '' => 1,
            in_array($unit, ['k', 'thousand'], true) => 1000,
            default => 100000,
        };

        if ($amount < 2000) {
            return null;
        }
        $perPerson = preg_match('/per\s*(?:head|person|pax)|each|\bpp\b|prati/u', $text) === 1;

        return [$amount, ! $perPerson && ($amount >= 100000 || str_contains($text, 'total') || str_contains($text, 'for all'))];
    }
}
