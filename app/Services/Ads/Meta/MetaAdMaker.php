<?php

namespace App\Services\Ads\Meta;

use App\Models\Integration;
use App\Models\PlatformCampaign;
use App\Services\Ads\AdFailed;
use App\Services\Ads\LeadForm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Makes a campaign on Meta: the campaign, who sees it, the lead form, the photo
 * and the ad. It is left paused, so nothing shows before every part is there.
 * After a failure a second call goes on where the first one stopped.
 *
 * Fields: https://developers.facebook.com/docs/graph-api/reference/ad-campaign
 */
class MetaAdMaker
{
    /** What a tap on the ad opens, and what Meta wants to hear for it. */
    private const TAPS = [
        'form' => ['objective' => 'OUTCOME_LEADS', 'goal' => 'LEAD_GENERATION', 'opens' => 'ON_AD'],
        'whatsapp' => ['objective' => 'OUTCOME_ENGAGEMENT', 'goal' => 'CONVERSATIONS', 'opens' => 'WHATSAPP'],
        'messenger' => ['objective' => 'OUTCOME_ENGAGEMENT', 'goal' => 'CONVERSATIONS', 'opens' => 'MESSENGER'],
        'page' => ['objective' => 'OUTCOME_TRAFFIC', 'goal' => 'LINK_CLICKS', 'opens' => 'WEBSITE'],
    ];

    /** Our words on the button: Meta's for a page, and for a form, which takes fewer. */
    private const BUTTONS = [
        'Get a quote' => ['GET_QUOTE', 'GET_QUOTE'], 'Learn more' => ['LEARN_MORE', 'LEARN_MORE'], 'Book now' => ['BOOK_TRAVEL', 'SIGN_UP'], 'Contact us' => ['CONTACT_US', 'GET_QUOTE'],
    ];

    /**
     * Money that Meta counts in whole units. For the rest it counts the
     * smallest coin, so 600 rupees are 60000.
     *
     * Docs: https://developers.facebook.com/docs/marketing-api/currencies
     */
    private const WHOLE_UNITS = ['CLP', 'COP', 'CRC', 'HUF', 'IDR', 'ISK', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

    public function __construct(private readonly MetaGraph $graph) {}

    public function make(Integration $account, PlatformCampaign $copy): void
    {
        $creative = $copy->campaign->creative;
        $tap = self::TAPS[$creative['tap'] ?? 'form'];
        $act = MetaGraph::act($account);

        $copy->external_id ?? $copy->update(['external_id' => $this->campaign($account, $copy, $tap)]);
        $copy->part('ad_set', fn () => $this->adSet($account, $copy, $tap));
        if ($tap['opens'] === 'ON_AD') {
            $copy->part('form', fn () => $this->id($this->graph->post($account, $account->credential('page_id').'/leadgen_forms', $this->form($copy), $this->graph->pageToken($account))));
        }
        if (isset($creative['photo'])) {
            $copy->part('photo', fn () => $this->photo($account, $creative['photo']));
        }
        $copy->part('creative', fn () => $this->id($this->graph->post($account, "{$act}/adcreatives", $this->creative($account, $copy))));
        $copy->part('ads', fn () => [$this->id($this->graph->post($account, "{$act}/ads", [
            'name' => $copy->campaign->name, 'adset_id' => $copy->parts['ad_set'], 'creative' => ['creative_id' => $copy->parts['creative']], 'status' => 'ACTIVE',
        ]))]);
    }

    /** @return array<string, int> empty when there is nothing to change */
    public function budget(Integration $account, ?float $daily, ?float $total): array
    {
        $units = fn (?float $amount) => $amount === null ? null : (int) round($amount * $this->unitsIn($account));

        return array_filter(['daily_budget' => $units($daily), 'lifetime_budget' => $units($total)]);
    }

    public function unitsIn(Integration $account): int
    {
        return in_array($account->config['currency'] ?? agency()->currency, self::WHOLE_UNITS, true) ? 1 : 100;
    }

    /** The last moment of a day where the ad account is. */
    public function endOf(Integration $account, CarbonInterface $day): string
    {
        return $this->startOf($account, $day->toImmutable()->addDay());
    }

    private function startOf(Integration $account, CarbonInterface $day): string
    {
        return CarbonImmutable::parse($day->toDateString(), $account->config['timezone'] ?? agency()->timezone)->toIso8601String();
    }

    private function campaign(Integration $account, PlatformCampaign $copy, array $tap): string
    {
        return $this->id($this->graph->post($account, MetaGraph::act($account).'/campaigns', [
            'name' => $copy->campaign->name, 'objective' => $tap['objective'], 'status' => 'PAUSED', 'buying_type' => 'AUCTION', 'special_ad_categories' => ['NONE'], 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
        ] + $this->budget($account, $copy->budget_daily, $copy->budget_total)));
    }

    private function adSet(Integration $account, PlatformCampaign $copy, array $tap): string
    {
        $campaign = $copy->campaign;

        return $this->id($this->graph->post($account, MetaGraph::act($account).'/adsets', array_filter([
            'campaign_id' => $copy->external_id, 'name' => $campaign->name, 'status' => 'ACTIVE', 'billing_event' => 'IMPRESSIONS', 'optimization_goal' => $tap['goal'], 'destination_type' => $tap['opens'],
            'promoted_object' => $tap['opens'] === 'WEBSITE' ? null : ['page_id' => $account->credential('page_id')], 'targeting' => $this->targeting($account, $copy),
            'start_time' => $campaign->starts_on?->isAfter(agency()->today()) ? $this->startOf($account, $campaign->starts_on) : null,
            'end_time' => $campaign->ends_on ? $this->endOf($account, $campaign->ends_on) : null,
        ])));
    }

    /** Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api/audiences/reference/targeting-search */
    private function targeting(Integration $account, PlatformCampaign $copy): array
    {
        $who = $copy->campaign->audience;
        [$from, $to] = array_map(intval(...), explode('-', $who['age'] ?? '18-65'));
        [$interests, $languages, $unknown] = [[], [], []];
        foreach ($who['interests'] ?? [] as $word) {
            $found = $this->search($account, 'adinterest', $word)[0] ?? null;
            $found ? $interests[] = ['id' => $found['id'], 'name' => $found['name']] : $unknown[] = $word;
        }
        foreach ($who['languages'] ?? [] as $word) {
            // "English (All)" stands for the British and the American kind.
            $known = collect($this->search($account, 'adlocale', $word));
            $found = $known->first(fn (array $row) => str_contains($row['name'], '(All)')) ?? $known->first();
            $found ? $languages[] = $found['key'] : $unknown[] = $word;
        }
        $unknown && $copy->remark('Meta does not know '.implode(', ', $unknown).', so the ad runs without it.');

        return array_filter([
            'geo_locations' => $this->places($account, $who['locations'] ?? []), 'age_min' => max(18, $from), 'age_max' => min(65, $to),
            'genders' => ['men' => [1], 'women' => [2]][$who['gender'] ?? 'all'] ?? null, 'locales' => $languages,
            'flexible_spec' => $interests ? [['interests' => $interests]] : null,
            'custom_audiences' => array_map(fn (string $id) => ['id' => $id], $copy->parts['show_to'] ?? []),
            'excluded_custom_audiences' => array_map(fn (string $id) => ['id' => $id], $copy->parts['hide_from'] ?? []),
            'publisher_platforms' => array_values(array_intersect($copy->campaign->channels, ['facebook', 'instagram'])),
        ]) + [
            // With 1, Meta may also show it to people outside this age and these interests.
            'targeting_automation' => ['advantage_audience' => 0],
        ];
    }

    /** Places by name, the ones at home first. No place means the whole country. */
    private function places(Integration $account, array $names): array
    {
        $home = agency()->country;
        $places = [];
        foreach ($names as $name) {
            $found = collect($this->search($account, 'adgeolocation', $name, ['location_types' => json_encode(['city', 'region', 'country'])]));
            $same = $found->filter(fn (array $row) => strcasecmp($row['name'], $name) === 0);
            $place = $same->firstWhere('country_code', $home) ?? $found->firstWhere('country_code', $home) ?? $same->first()
                ?? throw new AdFailed("Meta does not know the place \"{$name}\". Write it another way or take it out.");
            match ($place['type']) {
                'country' => $places['countries'][] = $place['key'],
                'region' => $places['regions'][] = ['key' => $place['key']],
                default => $places['cities'][] = ['key' => $place['key']],
            };
        }

        return $places ?: ['countries' => [$home]];
    }

    private function search(Integration $account, string $type, string $words, array $more = []): array
    {
        return $this->graph->get($account, 'search', ['type' => $type, 'q' => $words, 'limit' => 25] + $more)['data'] ?? [];
    }

    private function photo(Integration $account, string $path): string
    {
        $made = $this->graph->post($account, MetaGraph::act($account).'/adimages', ['bytes' => base64_encode((string) Storage::disk('public')->get($path))]);

        return collect($made['images'] ?? [])->first()['hash'] ?? throw new AdFailed('Meta did not take the photo. Use another one.');
    }

    private function creative(Integration $account, PlatformCampaign $copy): array
    {
        $creative = $copy->campaign->creative;

        return [
            'name' => $copy->campaign->name,
            'object_story_spec' => array_filter([
                'page_id' => $account->credential('page_id'), 'instagram_user_id' => $account->credential('instagram_id'),
                'link_data' => array_filter(['message' => $creative['text'], 'name' => $creative['headline'], 'description' => $creative['description'] ?? null, 'image_hash' => $copy->parts['photo'] ?? null]) + $this->opens($account, $copy),
            ]),
            // Meta adds products from a catalogue by itself unless it is told not to.
            'degrees_of_freedom_spec' => ['creative_features_spec' => ['product_extensions' => ['enroll_status' => 'OPT_OUT']]],
        ];
    }

    /** The button, and what it opens. Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api/ad-creative/messaging-ads/click-to-whatsapp */
    private function opens(Integration $account, PlatformCampaign $copy): array
    {
        $creative = $copy->campaign->creative;
        [$button, $onForm] = self::BUTTONS[$creative['cta'] ?? ''] ?? self::BUTTONS['Get a quote'];

        return match ($creative['tap'] ?? 'form') {
            'form' => ['link' => 'http://fb.me/', 'call_to_action' => ['type' => $onForm, 'value' => ['lead_gen_form_id' => $copy->parts['form']]]],
            'page' => ['link' => $link = LeadForm::page($copy->campaign), 'call_to_action' => ['type' => $button, 'value' => ['link' => $link]]],
            'whatsapp' => ['link' => 'https://api.whatsapp.com/send', 'call_to_action' => ['type' => 'WHATSAPP_MESSAGE', 'value' => ['app_destination' => 'WHATSAPP']], 'page_welcome_message' => $this->welcome($creative)],
            'messenger' => ['link' => 'https://www.facebook.com/'.$account->credential('page_id'), 'call_to_action' => ['type' => 'MESSAGE_PAGE', 'value' => ['app_destination' => 'MESSENGER']], 'page_welcome_message' => $this->welcome($creative)],
        };
    }

    /** The chat opens with the first message already typed. The traveller only presses send. */
    private function welcome(array $creative): string
    {
        return (string) json_encode([
            'type' => 'VISUAL_EDITOR', 'version' => 2, 'landing_screen_type' => 'welcome_message', 'media_type' => 'text',
            'text_format' => ['customer_action_type' => 'autofill_message', 'message' => ['text' => 'Hi! How can we help you plan your trip?', 'autofill_message' => ['content' => $creative['first_message'] ?? LeadForm::FIRST_MESSAGE]]],
        ]);
    }

    /** Docs: https://developers.facebook.com/docs/graph-api/reference/page/leadgen_forms */
    private function form(PlatformCampaign $copy): array
    {
        return [
            // A page can't have two forms with one name, and a second try may need a new one.
            'name' => Str::limit($copy->campaign->name, 100, '').', '.agency()->now()->format('j M Y H:i:s'),
            'questions' => array_map(fn (array $q) => $q['meta'] === 'CUSTOM' ? ['type' => 'CUSTOM', 'key' => $q['key'], 'label' => $q['label']] : ['type' => $q['meta']], LeadForm::questions($copy->campaign)),
            'privacy_policy' => ['url' => agency()->setting('leads.privacy_url'), 'link_text' => 'How we use your details'],
            'thank_you_page' => ['title' => 'Thank you', 'body' => 'We will write to you in a moment.', 'button_type' => 'VIEW_WEBSITE', 'button_text' => 'See our website', 'website_url' => agency()->website ?: LeadForm::page($copy->campaign)],
        ];
    }

    private function id(array $made): string
    {
        return (string) ($made['id'] ?? throw new AdFailed('Meta gave no answer that can be used. Try again.', canRetry: true));
    }
}
