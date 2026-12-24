<?php

namespace App\Http\Requests;

use App\Enums\TripItemKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A hotel, a car, a permit: the fields depend on the kind. */
class TripItemRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'kind' => ['required', Rule::enum(TripItemKind::class)], 'name' => ['required', 'string', 'max:160'],
            'vendor' => ['nullable', 'string', 'max:160'], 'vendor_phone' => ['nullable', 'string', 'max:30'], 'vendor_email' => ['nullable', 'email', 'max:180'],
            'reference' => ['nullable', 'string', 'max:80'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'sell' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'status' => ['required', Rule::in(['pending', 'requested', 'confirmed', 'cancelled'])], 'note' => ['nullable', 'string', 'max:1000'], 'details' => ['array'],
        ];
        foreach (TripItemKind::tryFrom((string) $this->input('kind'))?->fields() ?? [] as $key => $field) {
            $rules["details.{$key}"] = match ($field['type']) {
                'number' => ['nullable', 'integer', 'min:0', 'max:999'],
                'date', 'datetime' => ['nullable', 'date'],
                default => ['nullable', 'string', 'max:160'],
            };
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['name.required' => 'Give this item a name, such as the hotel.', 'vendor_email.email' => 'This email address does not look right.'];
    }

    /** Only the fields this kind knows, without the empty ones. */
    public function item(): array
    {
        $data = $this->validated();
        $known = TripItemKind::from($data['kind'])->fields();
        $data['details'] = array_filter(array_intersect_key($data['details'] ?? [], $known), filled(...));
        $data['cost'] = (float) ($data['cost'] ?? 0);
        $data['sell'] = (float) ($data['sell'] ?? 0);

        return $data;
    }
}
