<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Services\Leads\LeadDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used to add a lead and to change its details. */
class LeadRequest extends FormRequest
{
    public function rules(): array
    {
        $isNew = $this->isMethod('post');

        return [
            'name' => [$isNew ? 'required' : 'sometimes', 'string', 'max:120'],
            'phone' => ['nullable', $isNew ? 'required_without:email' : 'sometimes', 'string', 'max:32', 'regex:/^[0-9+()\-.\s]{6,}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'channel' => [$isNew ? 'required' : 'sometimes', Rule::enum(Channel::class)],
            'source' => ['nullable', 'string', 'max:255'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
            'language' => ['nullable', 'string', 'max:40'],
            'destination' => ['nullable', 'string', 'max:120'],
            'travel_date' => ['nullable', 'date'],
            'date_flexibility' => ['nullable', 'string', 'max:40'],
            'nights' => ['nullable', 'integer', 'between:1,60'],
            'adults' => ['nullable', 'integer', 'between:1,500'],
            'children' => ['nullable', 'integer', 'between:0,200'],
            'trip_type' => ['nullable', 'string', 'max:30'],
            'hotel_category' => ['nullable', 'string', 'max:40'],
            'pickup' => ['nullable', 'string', 'max:120'],
            'drop_off' => ['nullable', 'string', 'max:120'],
            'budget_per_person' => ['nullable', 'numeric', 'between:0,99999999'],
            'requests' => ['nullable', 'string', 'max:2000'],
            'package_name' => ['nullable', 'string', 'max:160'],
            'labels' => ['nullable', 'array'],
            'labels.*' => [Rule::in(array_keys(LeadDesk::LABELS))],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return ['phone.required_without' => 'Add a phone number or an email, so someone can answer.', 'phone.regex' => 'This does not look like a phone number.'];
    }

    public function details(): array
    {
        $data = $this->validated();
        if (array_key_exists('children', $data)) {
            $data['children'] ??= 0;
        }

        return $data;
    }
}
