<?php

namespace App\Services\Itineraries;

/**
 * The looks an itinerary can have. The Vue paper and the PDF both read these.
 */
final class Design
{
    public const ALL = [
        'journal' => ['name' => 'Journal', 'about' => 'One day per page', 'from' => '#127A5E', 'to' => '#0B3F30'],
        'classic' => ['name' => 'Classic', 'about' => 'Your house style', 'from' => '#127A5E', 'to' => '#0F5140'],
        'magazine' => ['name' => 'Magazine', 'about' => 'Big photos, like a brochure', 'from' => '#1B6B4F', 'to' => '#0B3F30'],
        'compact' => ['name' => 'Compact', 'about' => 'No photos, quick to read', 'from' => '#4A5B54', 'to' => '#2B3833'],
        'luxury' => ['name' => 'Luxury', 'about' => 'Dark cover and serif text', 'from' => '#241F1A', 'to' => '#0E0B08'],
        'warm' => ['name' => 'Warm', 'about' => 'Earthy and inviting', 'from' => '#C4623A', 'to' => '#8A3E22'],
        'minimal' => ['name' => 'Minimal', 'about' => 'Plain paper, all text', 'from' => '#8D968F', 'to' => '#5E6862'],
        'brochure' => ['name' => 'Brochure', 'about' => 'Adds about us and highlights', 'from' => '#1F4A38', 'to' => '#0A2019'],
    ];

    public const SECTIONS = [
        'overview' => 'Trip overview', 'days' => 'Day by day', 'hotels' => 'Where you stay',
        'included' => 'Included and not included', 'price' => 'Package price', 'notes' => 'Important notes',
    ];

    /**
     * Details filled in from the lead. Each one can be switched off. The team
     * then sees the "blank" to fill in by hand, and a traveller reads "words".
     */
    public const FIELDS = [
        'name' => ['label' => 'Customer name', 'blank' => '{{FULL_NAME}}', 'words' => 'you'],
        'dates' => ['label' => 'Travel dates', 'blank' => '{{TRAVEL_DATES}}', 'words' => 'your travel dates'],
        'people' => ['label' => 'Number of travellers', 'blank' => '{{PAX}}', 'words' => 'your group'],
        'hotel' => ['label' => 'Hotel category', 'blank' => '{{HOTEL_CATEGORY}}', 'words' => 'comfortable'],
        'pickup' => ['label' => 'Pickup point', 'blank' => '{{PICKUP}}', 'words' => 'your pickup point'],
        'drop' => ['label' => 'Drop point', 'blank' => '{{DROP}}', 'words' => 'your drop point'],
        'vehicle' => ['label' => 'Vehicle', 'blank' => '{{VEHICLE}}', 'words' => 'private car'],
        'price' => ['label' => 'Price', 'blank' => '{{PRICE_PER_PERSON}}', 'words' => 'on request'],
    ];

    /** Default switches: everything on, unless the agency sends plain documents. */
    public static function defaultOptions(): array
    {
        $agency = agency();
        $plain = $agency->setting('itinerary.mode') === 'plain';

        return [
            'sections' => array_map('boolval', $agency->setting('itinerary.sections', []) + array_fill_keys(array_keys(self::SECTIONS), true)),
            'fields' => $plain
                ? array_fill_keys(array_keys(self::FIELDS), false)
                : array_map('boolval', $agency->setting('itinerary.fields', []) + array_fill_keys(array_keys(self::FIELDS), true)),
            'footer_every_page' => true,
            'page_numbers' => true,
        ];
    }

    public static function vehicleFor(int $people): string
    {
        return match (true) {
            $people <= 4 => 'Sedan or Innova',
            $people <= 7 => 'Innova Crysta',
            $people <= 12 => 'Tempo Traveller, 12 seater',
            default => 'Coach',
        };
    }
}
