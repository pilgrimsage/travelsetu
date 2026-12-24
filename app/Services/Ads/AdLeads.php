<?php

namespace App\Services\Ads;

use App\Enums\Channel;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use App\Services\Ads\Meta\MetaAds;
use App\Services\Leads\FormEnquiry;
use App\Services\Leads\LeadFields;
use App\Services\Webhooks\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * People who come from an ad: they filled in its form, or opened a chat from
 * it. Each becomes a lead of the campaign that brought them.
 */
class AdLeads
{
    /** Our fields for what a form can ask. The rest of the answers goes into the notes of the lead. */
    private const FIELDS = ['name', 'phone', 'email', 'city', 'destination', 'travel_date', 'nights', 'adults', 'children', 'hotel_category', 'budget_per_person', 'pickup'];

    public function __construct(
        private readonly AdPlatforms $platforms,
        private readonly FormEnquiry $enquiries,
        private readonly LeadFields $fields,
        private readonly WebhookLog $log,
    ) {}

    /** Meta only tells us that there is a lead. What the person wrote has to be fetched. */
    public function fetch(string $id): ?Lead
    {
        $account = $this->platforms->account('meta_ads');

        return $account?->isLive() ? $this->take($account, app(MetaAds::class)->lead($account, $id)) : null;
    }

    /**
     * One lead from a form. It can reach us twice, by the platform's own
     * message and by our next look at the account, and still counts once.
     *
     * @param  array<string, mixed>  $found  See AdPlatform::leads()
     */
    public function take(Integration $account, array $found): ?Lead
    {
        $lead = null;
        if (! $found['is_test']) {
            $this->log->once($account->provider, "lead:{$found['id']}", 'lead', $found, function () use ($account, $found, &$lead) {
                return $this->isKnown($found) ? false : (bool) ($lead = $this->save($account, $found));
            });
        }

        return $lead;
    }

    /**
     * Shows what happens when somebody sends the form of an ad. The person and
     * the number are made up, so real channels leave them alone.
     */
    public function practise(PlatformCampaign $copy): Lead
    {
        $account = $this->platforms->account($copy->provider);
        $when = agency()->today()->addDays(75);

        return $this->take($account, [
            'id' => 'practice-'.Str::ulid(), 'campaign' => $copy->external_id, 'ad' => null, 'form' => null, 'click' => null, 'via' => $copy->provider === 'google_ads' ? 'google' : 'facebook', 'at' => null, 'is_test' => false,
            'answers' => ['full_name' => 'Practice Traveller', 'phone_number' => '+91 55500 '.random_int(10000, 99999), 'when_do_you_want_to_travel?' => $when->format('j F Y'), 'how_many_people_are_going?' => '2'],
        ]);
    }

    /**
     * What a chat that was opened from an ad says about the lead.
     *
     * @return array<string, mixed> Lead columns, for Inbound::receive()
     */
    public function fromChat(?string $adId, ?string $headline): array
    {
        $copy = $campaign = null;
        $account = $this->platforms->connected()->get('meta_ads');
        if ($account && filled($adId)) {
            $copy = PlatformCampaign::query()->where('provider', 'meta_ads')->whereJsonContains('parts->ads', $adId)->first();
            if ($copy === null && $account->isLive()) {
                try {
                    $campaign = $this->platforms->driver($account)->campaignOf($account, $adId);
                    $copy = $this->copy($account, $campaign);
                    $copy?->update(['parts' => ['ads' => [...($copy->parts['ads'] ?? []), $adId]] + $copy->parts]);
                } catch (AdFailed) {
                    // The message matters more than where it came from.
                }
            }
        }

        return [
            'campaign_id' => $copy?->campaign_id, 'source' => $copy?->campaign->name ?? Str::limit('Ad: '.($headline ?: $adId ?: 'opened a chat'), 190),
            'ad_trace' => array_filter(['platform' => 'meta_ads', 'campaign' => $copy?->external_id ?? $campaign, 'ad' => $adId]),
        ] + $this->trip($copy);
    }

    /** Leads that came in before we knew their campaign. */
    public function link(PlatformCampaign $copy): void
    {
        Lead::query()->whereNull('campaign_id')->where('ad_trace->platform', $copy->provider)->where('ad_trace->campaign', $copy->external_id)->get()
            ->each(fn (Lead $lead) => $lead->update(['campaign_id' => $copy->campaign_id, 'source' => $copy->campaign->name]));
    }

    private function save(Integration $account, array $found): Lead
    {
        $copy = $this->copy($account, $found['campaign']);
        $name = $copy?->campaign->name;

        return $this->enquiries->receive($this->read($found['answers']) + [
            'channel' => ['facebook' => Channel::Facebook, 'instagram' => Channel::Instagram][$found['via']] ?? Channel::Website,
            'source' => $name ?? (AdPlatforms::MANAGERS[$account->provider] === 'Google Ads' ? 'Google lead form' : 'Meta lead form'),
            'ad_trace' => array_filter(['platform' => $account->provider, 'is_practice' => $account->isSandbox()] + Arr::only($found, ['campaign', 'ad', 'form', 'click']) + ['lead' => $found['id']]),
        ] + $this->trip($copy), $copy?->campaign, form: $name ? "the form of your ad {$name}" : 'the form of an ad', greet: ! $account->isSandbox() || Integration::query()->linked()->whereIn('provider', ['whatsapp', 'email'])->doesntExist());
    }

    /** @return array<string, mixed> Lead columns */
    private function read(array $answers): array
    {
        $raw = $other = [];
        foreach ($answers as $question => $answer) {
            // Meta makes a key of each question: "how_many_people_are_going?"
            $question = str_replace('_', ' ', (string) $question);
            $field = $this->fields->asked($question);
            if (blank($answer)) {
                continue;
            }
            in_array($field, self::FIELDS, true) && ! isset($raw[$field]) ? $raw[$field] = (string) $answer : $other[$question] = $answer;
        }
        [$data, $problems] = $this->fields->clean($raw);
        // What can't be read as a date or a number is still worth reading for a person.
        foreach (array_keys($problems) as $field) {
            $other[str_replace('_', ' ', $field)] = $raw[$field];
        }
        $lines = collect($other)->map(fn ($answer, string $question) => Str::ucfirst(trim(rtrim($question, '?'))).': '.$answer)->implode("\n");

        return array_filter([
            'name' => $data['name'] ?? $data['phone'] ?? $data['email'] ?? 'Someone from an ad', 'requests' => trim((isset($data['city']) ? "From {$data['city']}.\n" : '').$lines) ?: null,
        ]) + Arr::except($data, ['city', 'notes']);
    }

    /** The ad says where the trip goes, so nobody has to ask. */
    private function trip(?PlatformCampaign $copy): array
    {
        $place = $copy?->campaign->creative['destination'] ?? null;

        return $place ? ['destination' => $place, 'package_name' => $place] : [];
    }

    private function copy(Integration $account, ?string $campaign): ?PlatformCampaign
    {
        return $campaign === null ? null : PlatformCampaign::query()->with('campaign')->where('provider', $account->provider)->where('external_id', $campaign)->first();
    }

    /** Google's message and its list of leads may call the same lead by two numbers, but the click is the same. */
    private function isKnown(array $found): bool
    {
        return Lead::query()->withTrashed()->where(fn ($q) => $q->where('ad_trace->lead', $found['id'])->when($found['click'], fn ($q, $click) => $q->orWhere('ad_trace->click', $click)))->exists();
    }
}
