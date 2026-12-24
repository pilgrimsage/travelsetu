<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Support\Pan;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CustomerRequest extends FormRequest
{
    public const PREFERENCES = ['hotel', 'meal', 'seat', 'vehicle', 'likes', 'avoid'];

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:190'],
            'language' => ['nullable', 'string', 'max:40'],
            'company' => ['nullable', 'string', 'max:160'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/'],
            'pan' => ['nullable', 'regex:'.Pan::PATTERN],
            'address' => ['nullable', 'string', 'max:250'],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'size:2'],
            'born_on' => ['nullable', 'date', 'before:today'],
            'married_on' => ['nullable', 'date', 'before_or_equal:today'],
            'source' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'labels' => ['array', 'max:12'],
            'labels.*' => ['string', 'max:40'],
            'preferences' => ['array:'.implode(',', self::PREFERENCES)],
            'preferences.*' => ['nullable', 'string', 'max:200'],
        ];

        // Someone who travelled before this system: their last trip puts them in the right lists.
        return $this->customer() ? $rules : $rules + [
            'trip.destination' => ['required', 'string', 'max:120'],
            'trip.starts_on' => ['required', 'date', 'before:today'],
            'trip.ends_on' => ['required', 'date', 'after_or_equal:trip.starts_on', 'before_or_equal:today'],
            'trip.total' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'trip.adults' => ['required', 'integer', 'min:1', 'max:500'],
            'trip.group_type' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required_without' => 'Add a phone number or an email.', 'gstin.regex' => 'This is not a valid GSTIN. It has 15 letters and digits.', 'pan.regex' => Pan::MESSAGE, 'trip.destination.required' => 'Write where they went.',
            'trip.starts_on.before' => 'This is for trips that are over. Use a new lead for a coming trip.', 'trip.ends_on.before_or_equal' => 'This is for trips that are over.', 'trip.ends_on.after_or_equal' => 'The trip ends before it starts.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['gstin' => $this->filled('gstin') ? strtoupper(preg_replace('/\s+/', '', (string) $this->input('gstin'))) : null, 'pan' => Pan::clean($this->input('pan'))]);
    }

    /** One person, one record. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $norm = Phone::normalise($this->input('phone'));
            $email = $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null;
            if ($norm === null && $this->filled('phone')) {
                $validator->errors()->add('phone', 'This phone number is not complete.');
            }
            $twin = $norm === null && $email === null ? null : Customer::query()->when($this->customer(), fn ($q, $me) => $q->whereKeyNot($me->id))
                ->where(fn ($q) => $q->when($norm, fn ($q) => $q->orWhere('phone_norm', $norm))->when($email, fn ($q) => $q->orWhere('email', $email)))->first();
            if ($twin) {
                $validator->errors()->add($norm !== null && $twin->phone_norm === $norm ? 'phone' : 'email', "{$twin->name} already has this one.");
            }
        }];
    }

    private function customer(): ?Customer
    {
        return $this->route('customer');
    }
}
