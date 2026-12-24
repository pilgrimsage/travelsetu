<?php

namespace App\Services\Trips;

use App\Enums\DocumentType;

/**
 * Tells what kind of place a trip goes to. That decides the papers each
 * traveller needs and whether TCS is collected. The names are in config/places.php.
 */
class Destinations
{
    /** domestic, permit (ID card and permit, no visa) or international. A place that nobody knows counts as international. */
    public function typeOf(?string $destination): string
    {
        $text = mb_strtolower((string) $destination);
        // Khajjiar is "mini Switzerland" and Shillong the "Scotland of the East", and both are in India.
        $withoutNicknames = preg_replace('/\b(?:mini|little) \w+|\b\w+ of (?:the east|india)\b/u', '', $text);

        return match (true) {
            $this->names($withoutNicknames, 'abroad') => 'international',
            $this->names($text, 'permit') => 'permit',
            $text === '', $this->names($text, 'india') => 'domestic',
            default => 'international',
        };
    }

    private function names(string $text, string $list): bool
    {
        return preg_match('/\b(?:'.implode('|', array_map(fn (string $place) => preg_quote($place, '/'), config("places.{$list}"))).')\b/u', $text) === 1;
    }

    /** @return array{required: array<int, string>, optional: array<int, string>} */
    public function rulesFor(string $type): array
    {
        return config("travelsetu.documents.{$type}");
    }

    /** @return array<int, array{key: string, label: string}> */
    public static function documentTypes(): array
    {
        return array_map(fn (DocumentType $type) => ['key' => $type->value, 'label' => $type->label()], DocumentType::cases());
    }
}
