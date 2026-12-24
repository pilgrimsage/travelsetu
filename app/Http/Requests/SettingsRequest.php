<?php

namespace App\Http\Requests;

use App\Services\Calendar\AppointmentDesk;
use App\Services\Itineraries\Design;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One form of the Settings page. "section" says which one, and only the fields
 * of that section are accepted.
 */
class SettingsRequest extends FormRequest
{
    public const SECTIONS = ['booking', 'leads', 'itinerary', 'ai', 'email', 'calls', 'aftersales', 'payments', 'tax', 'tcs', 'review_link', 'currency'];

    public function rules(): array
    {
        $time = ['required', 'date_format:H:i'];

        return ['section' => ['required', Rule::in(self::SECTIONS)]] + match ($this->input('section')) {
            'booking' => [
                'values.working_days' => ['required', 'array', 'min:1'], 'values.working_days.*' => ['integer', 'between:0,6', 'distinct'],
                'values.opens_at' => $time, 'values.closes_at' => [...$time, 'after:values.opens_at'],
                'values.lunch_from' => ['nullable', 'required_with:values.lunch_to', 'date_format:H:i'], 'values.lunch_to' => ['nullable', 'required_with:values.lunch_from', 'date_format:H:i', 'after:values.lunch_from'],
                'values.slot_minutes' => ['required', 'integer', 'between:10,240'], 'values.gap_minutes' => ['required', 'integer', 'between:0,120'],
                'values.earliest_hours' => ['required', 'integer', 'between:0,168'], 'values.latest_days' => ['required', 'integer', 'between:1,365'],
                'values.meeting_types' => ['required', 'array', 'min:1'], 'values.meeting_types.*' => [Rule::in(array_keys(AppointmentDesk::KINDS)), 'distinct'],
                'values.reminder_hours' => ['present', 'array', 'max:4'], 'values.reminder_hours.*' => ['integer', 'between:1,168', 'distinct'],
                'values.closed_dates' => ['present', 'array', 'max:200'], 'values.closed_dates.*' => ['date_format:Y-m-d', 'distinct'],
            ],
            'leads' => [
                'values.routing' => ['required', Rule::in(['round_robin', 'last_replied', 'person'])],
                'values.routing_user_id' => ['nullable', 'required_if:values.routing,person', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
                'values.reply_within_seconds' => ['nullable', Rule::in([30, 120, 300, 900])],
                'values.opening_message' => ['required', 'string', 'max:600'],
                'values.high_value_amount' => ['required', 'numeric', 'between:1,999999999'],
                'values.privacy_url' => ['nullable', 'url:https', 'max:300'],
            ],
            'itinerary' => [
                'values.mode' => ['required', Rule::in(['personalised', 'plain'])], 'values.who_can_save_master' => ['required', Rule::in(['admins', 'anyone'])],
                'values.default_design' => ['required', Rule::in(array_keys(Design::ALL))], 'values.quote_valid_days' => ['required', 'integer', 'between:1,90'],
                'values.categories' => ['required', 'array', 'min:1', 'max:20'], 'values.categories.*' => ['string', 'max:40', 'distinct:ignore_case'],
                'values.footer' => ['nullable', 'string', 'max:300'],
                'values.sections' => ['required', 'array:'.implode(',', array_keys(Design::SECTIONS))], 'values.sections.*' => ['boolean'],
                'values.fields' => ['required', 'array:'.implode(',', array_keys(Design::FIELDS))], 'values.fields.*' => ['boolean'],
            ],
            'ai' => ['values.tone' => ['required', 'string', 'max:600'], 'values.monthly_budget' => ['nullable', 'numeric', 'between:0,99999999']],
            'email' => ['values.signature' => ['nullable', 'string', 'max:600']],
            'calls' => ['values.keep_days' => ['required', 'integer', 'between:1,730'], 'values.consent_line' => ['required', 'string', 'max:300']],
            'aftersales' => ['values.max_per_month' => ['required', 'integer', 'between:0,10'], 'values.friend_gift' => ['nullable', 'string', 'max:80']],
            'payments' => [
                'values.advance_percent' => ['required', 'integer', 'between:1,100'], 'values.balance_due_days' => ['required', 'integer', 'between:0,180'],
                'values.reminder_days' => ['present', 'array', 'max:5'], 'values.reminder_days.*' => ['integer', 'between:0,60', 'distinct'],
                'values.invoice_prefix' => $prefix = ['required', 'string', 'max:6', 'regex:/^[A-Za-z0-9]+$/'], 'values.voucher_prefix' => $prefix, 'values.proforma_prefix' => $prefix,
                'values.invoice_terms' => ['nullable', 'string', 'max:300'],
            ],
            'tax' => [
                'values.enabled' => ['required', 'boolean'], 'values.gst_percent' => ['required', 'numeric', 'between:0,50'], 'values.sac' => ['required', 'digits_between:4,8'],
                'values.prices_include_tax' => ['required', 'boolean'],
            ],
            'tcs' => [
                'values.enabled' => ['required', 'boolean'], 'values.percent' => ['required', 'numeric', 'between:0.1,30'], 'values.percent_without_pan' => ['required', 'numeric', 'max:30', 'gte:values.percent'],
                'values.on_price_with_gst' => ['required', 'boolean'],
            ],
            'review_link' => ['values' => ['nullable', 'url:https', 'max:300']],
            'currency' => ['values' => ['required', Rule::in(array_keys(self::currencies()))]],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'values.working_days.required' => 'Pick at least one day.', 'values.closes_at.after' => 'Closing time is before opening time.', 'values.lunch_to.after' => 'The break ends before it starts.',
            'values.percent.between' => 'The rate is between 0.1% and 30%.', 'values.percent_without_pan.gte' => 'Without a PAN the rate is never lower than with one.',
            'values.lunch_from.required_with' => 'Say when the break starts.', 'values.lunch_to.required_with' => 'Say when the break ends.',
            'values.meeting_types.required' => 'Pick at least one kind of meeting.', 'values.routing_user_id.required_if' => 'Pick who gets the leads.', 'values.opening_message.required' => 'Write the first message.',
            'values.categories.required' => 'Keep at least one category.', 'values.invoice_prefix.regex' => 'Use letters and numbers only.', 'values.voucher_prefix.regex' => 'Use letters and numbers only.',
            'values.proforma_prefix.regex' => 'Use letters and numbers only.', 'values.sac.digits_between' => 'A SAC code has 4 to 8 digits.', 'values.url' => 'Paste a full link that starts with https://.', 'values.privacy_url.url' => 'Paste a full link that starts with https://.',
        ];
    }

    public function attributes(): array
    {
        return collect($this->input('values') instanceof \Countable || is_array($this->input('values')) ? array_keys((array) $this->input('values')) : [])
            ->mapWithKeys(fn ($key) => ["values.{$key}" => str_replace('_', ' ', (string) $key)])->all();
    }

    /** The cleaned values of the section, with numbers as numbers. */
    public function values(): mixed
    {
        $values = $this->validated('values');
        if (! is_array($values)) {
            return $values;
        }

        return match ($this->validated('section')) {
            'booking' => ['working_days' => self::numbers($values['working_days']), 'reminder_hours' => array_reverse(self::numbers($values['reminder_hours'])), 'closed_dates' => collect($values['closed_dates'])->sort()->values()->all()]
                + array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $values),
            'payments' => ['reminder_days' => array_reverse(self::numbers($values['reminder_days'])), 'advance_percent' => (int) $values['advance_percent'], 'balance_due_days' => (int) $values['balance_due_days'], 'invoice_terms' => (string) ($values['invoice_terms'] ?? '')]
                + array_map(fn ($v) => is_string($v) ? strtoupper($v) : $v, $values),
            'leads' => ['routing_user_id' => $values['routing'] === 'person' ? (int) $values['routing_user_id'] : null, 'reply_within_seconds' => isset($values['reply_within_seconds']) ? (int) $values['reply_within_seconds'] : null, 'high_value_amount' => (float) $values['high_value_amount'], 'privacy_url' => (string) ($values['privacy_url'] ?? '')] + $values,
            'itinerary' => ['quote_valid_days' => (int) $values['quote_valid_days'], 'footer' => (string) ($values['footer'] ?? ''), 'categories' => array_values($values['categories'])] + $values,
            'tax' => ['gst_percent' => (float) $values['gst_percent'], 'enabled' => (bool) $values['enabled'], 'prices_include_tax' => (bool) $values['prices_include_tax']] + $values,
            'tcs' => ['enabled' => (bool) $values['enabled'], 'percent' => (float) $values['percent'], 'percent_without_pan' => (float) $values['percent_without_pan'], 'on_price_with_gst' => (bool) $values['on_price_with_gst']],
            'calls' => ['keep_days' => (int) $values['keep_days']] + $values,
            'aftersales' => ['max_per_month' => (int) $values['max_per_month'], 'friend_gift' => rtrim((string) ($values['friend_gift'] ?? ''), '. ')],
            'email' => ['signature' => (string) ($values['signature'] ?? '')],
            'ai' => ['monthly_budget' => isset($values['monthly_budget']) ? (float) $values['monthly_budget'] : null] + $values,
            default => $values,
        };
    }

    /** @return array<string, string> */
    public static function currencies(): array
    {
        return ['INR' => 'Indian rupee', 'USD' => 'US dollar', 'EUR' => 'Euro', 'GBP' => 'British pound', 'AED' => 'UAE dirham', 'BTN' => 'Bhutanese ngultrum', 'NPR' => 'Nepalese rupee', 'BDT' => 'Bangladeshi taka', 'LKR' => 'Sri Lankan rupee', 'THB' => 'Thai baht', 'SGD' => 'Singapore dollar', 'MYR' => 'Malaysian ringgit', 'IDR' => 'Indonesian rupiah', 'AUD' => 'Australian dollar', 'CAD' => 'Canadian dollar'];
    }

    /** @return array<int, int> smallest first */
    private static function numbers(array $values): array
    {
        return collect($values)->map(fn ($v) => (int) $v)->sort()->values()->all();
    }
}
