<?php

namespace App\Services\Leads;

use App\Enums\Channel;
use App\Services\Ai\TripDetails;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Understands what other programs call the details of a lead, and tidies up the
 * values. Used for imported lists and for the answers of lead forms.
 */
class LeadFields
{
    private const NAMES = [
        'name' => ['name', 'customer', 'customer name', 'lead', 'lead name', 'traveller', 'full name', 'your name'],
        'phone' => ['phone', 'mobile', 'phone number', 'phone no', 'mobile number', 'mobile no', 'contact', 'contact number', 'contact no', 'whatsapp', 'whatsapp number', 'whatsapp no', 'work phone', 'work phone number'],
        'email' => ['email', 'e mail', 'email id', 'e mail id', 'email address', 'mail', 'mail id', 'work email'],
        'channel' => ['channel', 'platform', 'source channel'],
        'source' => ['source', 'lead source', 'campaign'],
        'city' => ['city', 'your city', 'location'],
        'destination' => ['destination', 'dest', 'place', 'trip', 'where', 'package', 'product'],
        'travel_date' => ['travel date', 'date', 'date of travel', 'departure', 'start date', 'departure date'],
        'nights' => ['nights', 'duration'],
        'adults' => ['adults', 'pax', 'people', 'persons', 'travellers', 'travelers', 'group size'],
        'children' => ['children', 'kids', 'child'],
        'hotel_category' => ['hotel', 'hotel category', 'category', 'star'],
        'budget_per_person' => ['budget', 'budget per person', 'budget pp', 'travel budget'],
        'pickup' => ['pickup', 'pick up', 'pickup point', 'departure city'],
        'drop_off' => ['drop', 'drop off', 'drop point'],
        'language' => ['language'],
        'notes' => ['notes', 'note', 'remarks', 'comment', 'comments', 'message', 'requirement', 'requirements'],
    ];

    /** Words in front that change nothing, and the fields where that is so. "Lead date" is not a travel date. */
    private const IN_FRONT = [
        '/^(your|customer|client|guest|traveller|lead|user|primary|contact) /' => ['name', 'phone', 'email', 'city'],
        '/^(total )?(no|num|number|count) of /' => ['nights', 'adults', 'children'],
    ];

    /** For whole questions. The first one that fits wins, so "how many nights" is not a number of people. */
    private const WORDS = [
        'budget_per_person' => 'budget|spend|price range', 'children' => 'child|children|kids?', 'nights' => 'nights?|days|how long|duration',
        'adults' => 'people|persons?|travell?ers|adults|pax|members|how many', 'travel_date' => 'date|when|month', 'hotel_category' => 'hotels?',
        'pickup' => 'pick ?up|start from|leave from|departure city', 'destination' => 'destination|where|place|package|which trip', 'city' => 'city',
    ];

    private const LENGTHS = ['source' => 200, 'city' => 100, 'destination' => 200, 'pickup' => 200, 'drop_off' => 200, 'hotel_category' => 40, 'language' => 40, 'notes' => 2000];

    public function __construct(private readonly TripDetails $details) {}

    /** The field a column heading stands for. */
    public function named(string $heading): ?string
    {
        $heading = $this->plain($heading);
        if ($field = $this->exactly($heading)) {
            return $field;
        }
        foreach (self::IN_FRONT as $words => $fields) {
            $field = $this->exactly((string) preg_replace($words, '', $heading));
            if (in_array($field, $fields, true)) {
                return $field;
            }
        }

        return null;
    }

    /** The field a question asks for, such as "How many people are going?". */
    public function asked(string $question): ?string
    {
        $field = $this->named($question);
        foreach ($field ? [] : self::WORDS as $key => $words) {
            if (preg_match("/\b({$words})\b/", $this->plain($question))) {
                return $key;
            }
        }

        return $field;
    }

    /**
     * @param  array<string, string>  $raw
     * @return array{0: array<string, mixed>, 1: array<string, string>} what could be read, and what is wrong with the rest
     */
    public function clean(array $raw): array
    {
        $raw = array_filter(array_map(trim(...), $raw), fn (string $value) => $value !== '');
        $data = $problems = [];
        if (isset($raw['name'])) {
            $data['name'] = Str::limit($raw['name'], 120, '');
        }
        foreach (array_intersect_key(self::LENGTHS, $raw) as $field => $length) {
            $data[$field] = Str::limit($raw[$field], $length, '');
        }
        if (isset($raw['phone'])) {
            Phone::normalise($raw['phone']) ? $data['phone'] = Str::limit($raw['phone'], 32, '') : $problems['phone'] = 'Phone number is not complete';
        }
        if (isset($raw['email'])) {
            filter_var($raw['email'], FILTER_VALIDATE_EMAIL) ? $data['email'] = Str::lower($raw['email']) : $problems['email'] = 'Email is not right';
        }
        if (isset($raw['travel_date'])) {
            ($date = $this->date($raw['travel_date'])) ? $data['travel_date'] = $date : $problems['travel_date'] = 'Travel date could not be read';
        }
        foreach (['nights' => 90, 'adults' => 500, 'children' => 100] as $field => $most) {
            if (isset($raw[$field])) {
                $number = preg_match('/\d+/', $raw[$field], $found) ? (int) $found[0] : $this->details->read($raw[$field], [], agency()->today())[$field] ?? null;
                $number !== null ? $data[$field] = min($number, $most) : $problems[$field] = 'This is not a number';
            }
        }
        if (isset($raw['budget_per_person'])) {
            ($amount = $this->amount($raw['budget_per_person'])) ? $data['budget_per_person'] = $amount : $problems['budget_per_person'] = 'Budget could not be read';
        }

        return [$data, $problems];
    }

    public function channel(?string $text): Channel
    {
        $text = Str::lower((string) $text);

        return match (true) {
            str_contains($text, 'whats') => Channel::WhatsApp,
            str_contains($text, 'insta') => Channel::Instagram,
            str_contains($text, 'face'), str_contains($text, 'messenger') => Channel::Facebook,
            str_contains($text, 'mail') => Channel::Email,
            str_contains($text, 'web'), str_contains($text, 'site'), str_contains($text, 'form') => Channel::Website,
            str_contains($text, 'walk'), str_contains($text, 'office') => Channel::WalkIn,
            str_contains($text, 'sms') => Channel::Sms,
            default => Channel::Phone,
        };
    }

    private function exactly(string $heading): ?string
    {
        foreach (self::NAMES as $field => $names) {
            if (in_array($heading, $names, true)) {
                return $field;
            }
        }

        return null;
    }

    private function plain(string $text): string
    {
        return Str::of($text)->lower()->replaceMatches('/[^\p{L}\p{N}]+/u', ' ')->squish()->toString();
    }

    /** The first amount in the text: "50k", "1.5 lakh" or "₹50,000 to ₹75,000". */
    private function amount(string $text): ?float
    {
        if (! preg_match('/(\d[\d,]*(?:\.\d+)?)\s*(k|thousand|lakhs?|lacs?|l)?\b/iu', $text, $found)) {
            return null;
        }
        $unit = Str::lower($found[2] ?? '');

        return (float) str_replace(',', '', $found[1]) * match (true) {
            $unit === '' => 1, in_array($unit, ['k', 'thousand'], true) => 1000, default => 100000,
        } ?: null;
    }

    private function date(string $text): ?string
    {
        // Excel stores dates as the number of days since 1900.
        if (preg_match('/^\d{5}(\.\d+)?$/', $text)) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $text)->toDateString();
        }
        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!d/m/y', '!d M Y', '!d F Y', '!M Y', '!F Y'] as $format) {
            // The plain PHP class, because Carbon throws when a format does not fit.
            $parsed = \DateTimeImmutable::createFromFormat($format, $text);
            if ($parsed !== false && ! (\DateTimeImmutable::getLastErrors()['warning_count'] ?? 0)) {
                return $parsed->format('Y-m-d');
            }
        }

        // Words such as "20 October" or "in March".
        return $this->details->read("in {$text}", [], agency()->today())['travel_date'] ?? null;
    }
}
