<?php

namespace App\Http\Requests;

use App\Enums\Page;
use App\Models\Integration;
use App\Services\Ads\AdPlatforms;
use App\Services\Ads\LaunchCheck;
use App\Services\Ads\LeadForm;
use App\Services\Marketing\Audiences;
use App\Support\Images;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CampaignRequest extends FormRequest
{
    public const GOALS = ['Leads', 'Traffic', 'Engagement', 'Bookings'];

    /** What can be on the button. The ad platforms only take these. */
    public const BUTTONS = ['Get a quote', 'Learn more', 'Book now', 'Contact us'];

    /** What a tap on the ad opens. */
    public const TAPS = ['form', 'whatsapp', 'messenger', 'page'];

    /** A draft can be half finished. What it needs to start is in LaunchCheck. */
    public function rules(): array
    {
        $group = Rule::in(array_keys(Audiences::GROUPS));

        return [
            'name' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['draft', 'active'])],
            'goal' => ['required', Rule::in(self::GOALS)],
            'channels' => ['nullable', 'array', 'max:11'],
            'channels.*' => [Rule::in([...self::switchedOn(), ...($this->route('campaign')?->channels ?? [])])],
            'budget_kind' => ['required', Rule::in(['daily', 'total'])],
            'budget' => ['nullable', 'numeric', 'between:1,99999999'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'audience' => ['nullable', 'array'],
            'audience.locations' => ['nullable', 'array', 'max:25'], 'audience.locations.*' => ['string', 'max:80'],
            'audience.age' => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'audience.gender' => ['nullable', Rule::in(['all', 'women', 'men'])],
            'audience.languages' => ['nullable', 'array', 'max:15'], 'audience.languages.*' => ['string', 'max:40'],
            'audience.interests' => ['nullable', 'array', 'max:20'], 'audience.interests.*' => ['string', 'max:80'],
            'audience.groups' => ['nullable', 'array'], 'audience.groups.*' => [$group],
            'audience.alike' => ['nullable', 'array'], 'audience.alike.*' => [$group],
            'audience.without' => ['nullable', 'array'], 'audience.without.*' => [$group],
            'creative' => ['nullable', 'array'],
            'creative.destination' => ['nullable', 'string', 'max:120'],
            'creative.description' => ['nullable', 'string', 'max:150'],
            'creative.tags' => ['nullable', 'array', 'max:12'], 'creative.tags.*' => ['string', 'max:40'],
            'creative.headline' => ['nullable', 'string', 'max:80'],
            'creative.text' => ['nullable', 'string', 'max:600'],
            'creative.cta' => ['nullable', Rule::in([...self::BUTTONS, $this->route('campaign')?->creative['cta'] ?? self::BUTTONS[0]])],
            'creative.tap' => ['nullable', Rule::in(self::TAPS)],
            'creative.ask' => ['nullable', 'array'], 'creative.ask.*' => [Rule::in(array_diff(array_keys(LeadForm::QUESTIONS), LeadForm::ALWAYS))],
            'creative.first_message' => ['nullable', 'string', 'max:300'],
            'creative.photo' => ['nullable', 'string', 'max:200', fn (string $a, mixed $path, Closure $fail) => Images::isOwn($path) || $fail('Choose a photo from your own library.')],
            'creative.keywords' => ['nullable', 'array', 'max:20'], 'creative.keywords.*' => ['string', 'max:80', 'regex:/^[^!@%,*(){}<>;~`|]+$/', 'distinct:ignore_case'],
            'creative.headlines' => ['nullable', 'array', 'max:15'], 'creative.headlines.*' => ['string', 'max:30', 'distinct:ignore_case'],
            'creative.texts' => ['nullable', 'array', 'max:4'], 'creative.texts.*' => ['string', 'max:90', 'distinct:ignore_case'],
        ];
    }

    /** @return array<int, Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('status') !== 'active' || $this->isPosted() || $validator->errors()->isNotEmpty()) {
                return;
            }
            // From here on it costs money.
            if (! $this->user()->canOpen(Page::Marketing, 3)) {
                $validator->errors()->add('status', 'Someone with checker rights has to start it. Save it as a draft and tell them.');
            }
            foreach (app(LaunchCheck::class)->problems($this->campaign()) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    /** It is on an ad platform already, so only its name, budget and end date can still change. */
    public function isPosted(): bool
    {
        return (bool) $this->route('campaign')?->platforms()->exists();
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the campaign a name.', 'channels.*.in' => 'Switch this platform on in Settings, Marketing first.', 'ends_on.after_or_equal' => 'The end date is before the start date.',
            'creative.headlines.*.max' => 'Google takes at most 30 letters in a headline.', 'creative.texts.*.max' => 'Google takes at most 90 letters in a line of text.',
            'creative.headlines.*.distinct' => 'Two headlines are the same.', 'creative.texts.*.distinct' => 'Two lines are the same.', 'creative.keywords.*.distinct' => 'This one is in the list twice.', 'creative.keywords.*.regex' => 'Use letters and numbers only.',
        ];
    }

    /** @return array<int, string> platforms the agency can plan for: the big three always, the others once they are switched on in Settings */
    public static function switchedOn(): array
    {
        $on = Integration::query()->whereIn('status', ['connected', 'sandbox', 'error'])->pluck('provider')->all();

        return array_keys(array_filter(AdPlatforms::CONNECTIONS, fn (string $provider, string $key) => isset(AdPlatforms::CHANNELS[$key]) || in_array($provider, $on, true), ARRAY_FILTER_USE_BOTH));
    }

    /** Columns of the campaigns table. */
    public function campaign(): array
    {
        $data = $this->validated();
        $channels = array_values(array_unique($data['channels'] ?? []));
        $creative = array_filter($data['creative'] ?? [], fn ($v) => $v !== null && $v !== []);
        // Every list of campaigns shows the headline. A search ad has several.
        $creative += array_filter(['headline' => $creative['headlines'][0] ?? null, 'text' => $creative['texts'][0] ?? null]);

        return [
            'name' => $data['name'], 'status' => $data['status'], 'type' => "{$data['goal']} Campaign", 'platform' => $channels[0] ?? 'facebook', 'channels' => $channels,
            'audience' => array_filter($data['audience'] ?? [], fn ($v) => $v !== null && $v !== []), 'creative' => $creative,
            'budget_daily' => $data['budget_kind'] === 'daily' ? ($data['budget'] ?? null) : null, 'budget_total' => $data['budget_kind'] === 'total' ? ($data['budget'] ?? null) : null,
            'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
        ];
    }
}
