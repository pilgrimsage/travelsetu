<?php

namespace App\Services\Itineraries;

use App\Models\ItineraryTemplate;
use App\Models\ItineraryVersion;
use App\Services\Payments\Tcs;
use App\Support\Images;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * An itinerary ready to be shown: blanks filled in, prices formatted, hidden
 * sections left out. The shared page, PDF, Word and Excel files all use it.
 *
 * resources/js/lib/itinerary.js builds the same shape in the browser for the
 * live preview. Change both together.
 */
class ItineraryDocument
{
    public function __construct(private readonly Tcs $tcs) {}

    /** What the traveller reads. Nothing in it is left as a {{BLANK}}. */
    public function forTraveller(ItineraryVersion $version): array
    {
        return $this->fromVersion($version, forTraveller: true);
    }

    public function fromVersion(ItineraryVersion $version, bool $forTraveller = false): array
    {
        $fields = $version->options['fields'] ?? [];
        $trip = $version->content['trip'] ?? [];

        $people = $version->adults.' adult'.($version->adults === 1 ? '' : 's')
            .($version->children ? ", {$version->children} child".($version->children === 1 ? '' : 'ren') : '');

        $known = collect([
            'name' => $trip['name'] ?? null, 'dates' => isset($trip['travel_date']) ? CarbonImmutable::parse($trip['travel_date'])->format('j M Y') : null, 'people' => $people,
            'hotel' => $trip['hotel'] ?? null, 'pickup' => $trip['pickup'] ?? null, 'drop' => $trip['drop'] ?? null, 'vehicle' => $trip['vehicle'] ?? null,
        ])->map(fn (mixed $value, string $field) => ($fields[$field] ?? true) && filled($value) ? (string) $value : null);
        $words = $known->map(fn (?string $value, string $field) => $value ?? Design::FIELDS[$field][$forTraveller ? 'words' : 'blank'])->all();
        // A row in the list of facts is left out for the traveller when there is nothing to say.
        $facts = $forTraveller ? $known->all() : $words;
        if ($forTraveller && ($fields['dates'] ?? true)) {
            $facts['dates'] ??= 'To be decided';
        }

        $options = $version->options;
        $showPrice = $fields['price'] ?? true;
        if ($forTraveller && ! $showPrice) {
            $options['sections']['price'] = false;
        }

        return $this->build($version->content, $options, $version->itinerary->nights, $words, $facts, $this->price($version, $showPrice, $forTraveller), $this->tcs->warning($version->itinerary->destination)) + [
            'ref' => $version->itinerary->ref,
            'version' => $version->number,
        ];
    }

    public function fromTemplate(ItineraryTemplate $template): array
    {
        $words = array_map(fn (array $field) => $field['blank'], Design::FIELDS);

        return $this->build($template->content, ['design' => $template->design] + Design::defaultOptions(), $template->nights, $words, $words, [
            'show' => true, 'per_person' => Design::FIELDS['price']['blank'], 'total' => null, 'was' => null, 'saving' => null, 'people' => null, 'valid_until' => null,
        ], $this->tcs->warning($template->destination)) + ['ref' => null, 'version' => null];
    }

    /**
     * @param  array<string, ?string>  $words  what stands in a sentence, by field
     * @param  array<string, ?string>  $facts  what stands in the list of facts, by field
     * @param  ?string  $tcs  told under "Not included", so the invoice is no surprise
     */
    private function build(array $content, array $options, int $nights, array $words, array $facts, array $price, ?string $tcs): array
    {
        $agency = agency();
        $blanks = collect($words)->mapWithKeys(fn (?string $value, string $field) => [Design::FIELDS[$field]['blank'] => $value])->all();
        $fill = fn (?string $text) => strtr((string) $text, $blanks);
        $sections = $options['sections'] ?? [];
        $columns = collect($content['hotels'] ?? [])->flatMap(fn ($hotel) => array_keys($hotel['options'] ?? []))->unique()->values()->all();

        return [
            'design' => $options['design'] ?? 'journal',
            'sections' => array_map('boolval', $sections + array_fill_keys(array_keys(Design::SECTIONS), true)),
            'title' => $fill($content['title'] ?? ''),
            'route' => $fill($content['route'] ?? ''),
            'duration' => "{$nights} nights / ".($nights + 1).' days',
            'cover' => Images::url($content['cover'] ?? null),
            'cover_path' => $content['cover'] ?? null,
            'prepared_for' => $facts['name'],
            'travel_date' => $facts['dates'],
            'people' => $facts['people'],
            'overview' => array_values(array_filter([
                ['label' => 'Duration', 'value' => "{$nights} nights / ".($nights + 1).' days'],
                ['label' => 'Start point', 'value' => $facts['pickup']],
                ['label' => 'End point', 'value' => $facts['drop']],
                ['label' => 'Hotel category', 'value' => $facts['hotel']],
                ['label' => 'Travellers', 'value' => $facts['people']],
                ['label' => 'Vehicle', 'value' => $facts['vehicle']],
            ], fn (array $row) => filled($row['value']))),
            'about' => $fill($content['about'] ?? ''),
            'highlights' => array_map(fn ($row) => ['title' => $fill($row['title'] ?? ''), 'text' => $fill($row['text'] ?? '')], $content['highlights'] ?? []),
            'days' => array_map(fn (array $day, int $i) => [
                'number' => $i + 1,
                'title' => $fill($day['title'] ?? ''),
                'drive' => $fill($day['drive'] ?? ''),
                'lines' => array_values(array_map(fn (string $line) => $this->line($fill($line)), array_filter($day['lines'] ?? [], fn ($line) => trim($line) !== ''))),
                'photo' => Images::url($day['photo'] ?? null),
                'photo_path' => $day['photo'] ?? null,
            ], $content['days'] ?? [], array_keys($content['days'] ?? [])),
            'hotels' => [
                'columns' => $columns,
                'rows' => array_map(fn (array $hotel) => [
                    'town' => $hotel['town'] ?? '', 'nights' => $hotel['nights'] ?? '',
                    'cells' => array_map(fn ($column) => $hotel['options'][$column] ?? '', $columns),
                ], $content['hotels'] ?? []),
            ],
            'included' => array_map($fill, $content['included'] ?? []),
            'excluded' => array_values(array_filter([...array_map($fill, $content['excluded'] ?? []), $tcs])),
            'notes' => array_map($fill, $content['notes'] ?? []),
            'price' => $price,
            'closing' => $content['closing'] ?? 'Thank you for planning your trip with us.',
            'footer' => [
                'text' => (string) $agency->setting('itinerary.footer'),
                'every_page' => (bool) ($options['footer_every_page'] ?? true),
                'page_numbers' => (bool) ($options['page_numbers'] ?? true),
            ],
            'agency' => [
                'name' => $agency->name, 'tagline' => $agency->tagline, 'address' => implode(', ', $agency->addressLines()),
                'phone' => $agency->support_phone, 'email' => $agency->support_email, 'website' => $agency->website,
                'gstin' => $agency->gstin, 'logo' => Images::url($agency->logo_path), 'logo_path' => $agency->logo_path,
            ],
        ];
    }

    private function price(ItineraryVersion $version, bool $show, bool $forTraveller): array
    {
        $money = fn (?float $amount) => $amount === null ? null : agency()->money($amount, $version->currency);
        $base = $version->base_price;
        $cheaper = $version->show_original_price && $base && $version->price_per_person !== null && $version->price_per_person < $base;

        return [
            'show' => $show,
            'per_person' => ! $show ? ($forTraveller ? null : Design::FIELDS['price']['blank']) : ($version->price_per_person ? $money($version->price_per_person) : 'Price on request'),
            'total' => $show && $version->total ? $money($version->total) : null,
            'was' => $show && $cheaper ? $money($base) : null,
            'saving' => $show && $cheaper ? $money(Money::round(($base - $version->price_per_person) * $version->people())) : null,
            'people' => $version->people(),
            'valid_until' => $version->valid_until?->format('j M Y'),
        ];
    }

    /** Pulls "Morning:" or "Lunch:" out of a line so it can be printed bold. */
    private function line(string $text): array
    {
        if (preg_match('/^([A-Z][\p{L} \/&\'()]{2,40}):\s*(.+)$/u', $text, $m)) {
            return ['label' => $m[1], 'text' => $m[2], 'is_tip' => preg_match('/^(tips?|notes?)$/i', $m[1]) === 1];
        }

        return ['label' => null, 'text' => $text, 'is_tip' => false];
    }
}
