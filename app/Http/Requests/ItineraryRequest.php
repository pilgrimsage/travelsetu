<?php

namespace App\Http\Requests;

use App\Services\Itineraries\Design;
use App\Support\Images;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The words, pictures and look of an itinerary or a master plan. */
class ItineraryRequest extends FormRequest
{
    public const CURRENCIES = ['INR', 'USD', 'EUR', 'GBP', 'AED', 'SGD', 'THB', 'AUD', 'BTN', 'NPR'];

    public function rules(): array
    {
        $own = fn (string $attribute, mixed $path, Closure $fail) => Images::isOwn($path) || $fail('Choose a photo from your own library.');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'destination' => ['sometimes', 'required', 'string', 'max:120'],
            'hotel_category' => ['sometimes', 'nullable', 'string', 'max:40'],
            'category' => ['sometimes', 'nullable', 'string', 'max:40'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:120'],

            'content' => ['required', 'array'],
            'content.title' => ['required', 'string', 'max:160'],
            'content.route' => ['nullable', 'string', 'max:200'],
            'content.about' => ['nullable', 'string', 'max:2000'],
            'content.closing' => ['nullable', 'string', 'max:400'],
            'content.cover' => ['nullable', 'string', 'max:200', $own],
            'content.days' => ['required', 'array', 'min:1', 'max:45'],
            'content.days.*.title' => ['nullable', 'string', 'max:200'],
            'content.days.*.drive' => ['nullable', 'string', 'max:200'],
            'content.days.*.photo' => ['nullable', 'string', 'max:200', $own],
            'content.days.*.lines' => ['nullable', 'array', 'max:40'],
            'content.days.*.lines.*' => ['nullable', 'string', 'max:1200'],
            'content.hotels' => ['nullable', 'array', 'max:40'],
            'content.hotels.*.town' => ['nullable', 'string', 'max:120'],
            'content.hotels.*.nights' => ['nullable', 'integer', 'between:0,60'],
            'content.hotels.*.options' => ['nullable', 'array', 'max:8'],
            'content.hotels.*.options.*' => ['nullable', 'string', 'max:200'],
            'content.highlights' => ['nullable', 'array', 'max:12'],
            'content.highlights.*.title' => ['nullable', 'string', 'max:120'],
            'content.highlights.*.text' => ['nullable', 'string', 'max:600'],
            ...collect(['included', 'excluded', 'notes'])->flatMap(fn (string $list) => [
                "content.{$list}" => ['nullable', 'array', 'max:60'], "content.{$list}.*" => ['nullable', 'string', 'max:600'],
            ])->all(),
            'content.trip' => ['nullable', 'array'],
            'content.trip.name' => ['nullable', 'string', 'max:120'],
            'content.trip.travel_date' => ['nullable', 'date'],
            'content.trip.pickup' => ['nullable', 'string', 'max:120'],
            'content.trip.drop' => ['nullable', 'string', 'max:120'],
            'content.trip.hotel' => ['nullable', 'string', 'max:40'],
            'content.trip.vehicle' => ['nullable', 'string', 'max:120'],

            'design' => ['sometimes', Rule::in(array_keys(Design::ALL))],
            'options' => ['sometimes', 'array'],
            'options.design' => ['sometimes', Rule::in(array_keys(Design::ALL))],
            'options.sections.*' => ['boolean'],
            'options.fields.*' => ['boolean'],
            'options.footer_every_page' => ['boolean'],
            'options.page_numbers' => ['boolean'],

            'currency' => ['sometimes', Rule::in(self::CURRENCIES)],
            'adults' => ['sometimes', 'integer', 'between:1,500'],
            'children' => ['sometimes', 'integer', 'between:0,200'],
            'price_item_id' => ['sometimes', 'nullable', 'integer', Rule::exists('price_items', 'id')->where('status', 'approved')],
            'base_price' => ['sometimes', 'nullable', 'numeric', 'between:0,99999999'],
            'supplier_cost' => ['sometimes', 'nullable', 'numeric', 'between:0,99999999'],
            'discount_type' => ['sometimes', 'nullable', Rule::in(['amount', 'percent'])],
            'discount_value' => ['sometimes', 'nullable', 'numeric', 'min:0', Rule::when($this->input('discount_type') === 'percent', 'max:100', 'max:99999999')],
            'discount_reason' => ['sometimes', 'nullable', 'string', 'max:120'],
            'show_original_price' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'content.title.required' => 'Give the itinerary a title.',
            'content.days.required' => 'Keep at least one day.', 'content.days.min' => 'Keep at least one day.',
            'discount_value.max' => 'A discount can’t be more than 100%.',
        ];
    }

    /** The content in the shape every page and file expects, without empty lines. */
    public function content(): array
    {
        $in = $this->validated('content');
        $text = fn (mixed $value) => trim((string) $value);
        $list = fn (?array $lines) => array_values(array_filter(array_map($text, $lines ?? []), fn (string $line) => $line !== ''));

        return array_filter([
            'title' => $text($in['title']),
            'route' => $text($in['route'] ?? ''),
            'about' => $text($in['about'] ?? ''),
            'closing' => $text($in['closing'] ?? '') ?: null,
            'cover' => $in['cover'] ?? null,
            'days' => array_values(array_map(fn (array $day) => array_filter([
                'title' => $text($day['title'] ?? ''), 'drive' => $text($day['drive'] ?? ''), 'lines' => $list($day['lines'] ?? null), 'photo' => $day['photo'] ?? null,
            ], fn ($value) => $value !== null), $in['days'])),
            'hotels' => array_values(array_map(fn (array $hotel) => [
                'town' => $text($hotel['town'] ?? ''), 'nights' => (int) ($hotel['nights'] ?? 0), 'options' => array_map($text, $hotel['options'] ?? []),
            ], $in['hotels'] ?? [])),
            'highlights' => array_values(array_map(fn (array $row) => ['title' => $text($row['title'] ?? ''), 'text' => $text($row['text'] ?? '')], $in['highlights'] ?? [])),
            'included' => $list($in['included'] ?? null),
            'excluded' => $list($in['excluded'] ?? null),
            'notes' => $list($in['notes'] ?? null),
            'trip' => $in['trip'] ?? null,
        ], fn ($value) => $value !== null);
    }

    /** What ItineraryBuilder::save() takes. */
    public function version(): array
    {
        $data = $this->safe()->only(['options', 'currency', 'adults', 'children', 'price_item_id', 'base_price', 'supplier_cost', 'discount_type', 'discount_value', 'discount_reason', 'show_original_price']);
        if (array_key_exists('discount_value', $data)) {
            $data['discount_value'] ??= 0;
        }

        return ['content' => $this->content()] + $data;
    }
}
