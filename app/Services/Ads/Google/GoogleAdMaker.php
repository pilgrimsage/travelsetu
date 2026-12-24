<?php

namespace App\Services\Ads\Google;

use App\Models\Integration;
use App\Models\PlatformCampaign;
use App\Services\Ads\AdFailed;
use App\Services\Ads\LeadForm;
use Illuminate\Support\Str;

/**
 * Makes a search campaign on Google: budget, campaign, who sees it, the words
 * people search for, and the ad. Google takes all of it in one call or none of
 * it. The campaign is left paused.
 *
 * Fields: https://developers.google.com/google-ads/api/docs/campaigns/search-campaigns/getting-started
 */
class GoogleAdMaker
{
    public const MICROS = 1_000_000;

    /** Youngest and oldest of each group Google knows. */
    private const AGES = ['18_24' => [18, 24], '25_34' => [25, 34], '35_44' => [35, 44], '45_54' => [45, 54], '55_64' => [55, 64], '65_UP' => [65, 120]];

    private const BUTTONS = ['Get a quote' => 'GET_QUOTE', 'Learn more' => 'LEARN_MORE', 'Book now' => 'BOOK_NOW', 'Contact us' => 'CONTACT_US'];

    public function __construct(private readonly GoogleApi $api) {}

    public function make(Integration $account, PlatformCampaign $copy): void
    {
        if ($copy->external_id === null) {
            $this->campaign($account, $copy);
        }
        if (($copy->campaign->creative['tap'] ?? 'form') === 'form' && ! isset($copy->parts['form'])) {
            try {
                filled(agency()->setting('leads.privacy_url')) || throw new AdFailed('It needs a link to your privacy page. Add it in Settings, New leads.');
                $copy->part('form', fn () => $this->form($account, $copy));
            } catch (AdFailed $e) {
                $e->canRetry && throw $e;
                // Google keeps forms for accounts it has known for a while. The ad works without one.
                $copy->part('form', fn () => 'none');
                $copy->remark("The form inside the ad could not be added, so the ad opens your enquiry page. {$e->getMessage()}");
            }
        }
    }

    /** @return array<string, string> */
    public static function money(?float $daily, ?float $total): array
    {
        $micros = fn (float $amount) => (string) (int) round($amount * self::MICROS);

        return $total !== null ? ['totalAmountMicros' => $micros($total)] : ($daily !== null ? ['amountMicros' => $micros($daily)] : []);
    }

    private function campaign(Integration $account, PlatformCampaign $copy): void
    {
        $campaign = $copy->campaign;
        $customer = GoogleApi::customer($account);
        // Two campaigns can't have one name.
        $name = Str::limit($campaign->name, 200, '')." ({$copy->id})";
        if ($made = $this->madeBefore($account, $copy, $name)) {
            $copy->update(['external_id' => (string) $made['campaign']['id'], 'parts' => ['budget' => $made['campaignBudget']['resourceName'], 'campaign' => $made['campaign']['resourceName']] + $copy->parts]);

            return;
        }
        // Names for things that do not exist yet, so one call can hold them all.
        [$budget, $new, $group] = ["{$customer}/campaignBudgets/-1", "{$customer}/campaigns/-2", "{$customer}/adGroups/-3"];
        $isLater = $campaign->starts_on?->isAfter(agency()->today());
        $isTotal = $copy->budget_total !== null;

        $answer = $this->api->ads($account, "{$customer}/googleAds:mutate", ['mutateOperations' => [
            $this->create('campaignBudget', ['resourceName' => $budget, 'deliveryMethod' => 'STANDARD', 'explicitlyShared' => false, 'period' => $isTotal ? 'CUSTOM_PERIOD' : 'DAILY'] + self::money($copy->budget_daily, $copy->budget_total)),
            $this->create('campaign', array_filter([
                'resourceName' => $new, 'name' => $name, 'status' => 'PAUSED', 'advertisingChannelType' => 'SEARCH', 'campaignBudget' => $budget,
                'startDateTime' => $isLater || $isTotal ? ($isLater ? $campaign->starts_on : agency()->today())->format('Y-m-d 00:00:00') : null, 'endDateTime' => $campaign->ends_on?->format('Y-m-d 23:59:59'),
                'geoTargetTypeSetting' => ['positiveGeoTargetType' => 'PRESENCE'], 'containsEuPoliticalAdvertising' => 'DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING',
                // With a booking to learn from Google looks for more of them. Without, for the most clicks.
                $account->credential('conversion_action') ? 'maximizeConversions' : 'targetSpend' => new \stdClass,
            ]) + ['networkSettings' => ['targetGoogleSearch' => true, 'targetSearchNetwork' => false, 'targetContentNetwork' => false, 'targetPartnerSearchNetwork' => false]]),
            ...array_map(fn (array $criterion) => $this->create('campaignCriterion', ['campaign' => $new] + $criterion), $this->whereAndWho($account, $copy)),
            $this->create('adGroup', array_filter([
                'resourceName' => $group, 'name' => 'Ads', 'campaign' => $new, 'type' => 'SEARCH_STANDARD', 'status' => 'ENABLED',
                'targetingSetting' => ! empty($copy->parts['show_to']) ? ['targetRestrictions' => [['targetingDimension' => 'AUDIENCE', 'bidOnly' => false]]] : null,
            ])),
            ...array_map(fn (array $criterion) => $this->create('adGroupCriterion', ['adGroup' => $group] + $criterion), $this->whatAndAge($account, $copy)),
            $this->create('adGroupAd', ['adGroup' => $group, 'status' => 'ENABLED', 'ad' => ['finalUrls' => [LeadForm::page($campaign)], 'responsiveSearchAd' => [
                'headlines' => $this->lines($campaign->creative['headlines'] ?? []), 'descriptions' => $this->lines($campaign->creative['texts'] ?? []),
            ]]]),
        ]]);

        $names = collect($answer['mutateOperationResponses'] ?? [])->collapse()->map(fn (array $made) => $made['resourceName'] ?? null);
        $copy->update([
            'external_id' => Str::afterLast($names['campaignResult'] ?? throw new AdFailed('Google gave no answer that can be used. Try again.', canRetry: true), '/'),
            'parts' => ['budget' => $names['campaignBudgetResult'] ?? null, 'campaign' => $names['campaignResult']] + $copy->parts,
        ]);
    }

    /** An earlier try can have worked although its answer got lost on the way. */
    private function madeBefore(Integration $account, PlatformCampaign $copy, string $name): ?array
    {
        $rows = $this->api->search($account, "SELECT campaign.id, campaign.name, campaign_budget.resource_name FROM campaign WHERE campaign.status = 'PAUSED' AND campaign.name LIKE '% ({$copy->id})'");

        return collect($rows)->first(fn (array $row) => $row['campaign']['name'] === $name);
    }

    /** Places, languages, and people who should not see it. */
    private function whereAndWho(Integration $account, PlatformCampaign $copy): array
    {
        $who = $copy->campaign->audience;
        $languages = array_map(fn (string $name) => ['language' => ['languageConstant' => $name]], $this->languages($account, $copy, $who['languages'] ?? []));
        $hidden = array_map(fn (string $id) => ['negative' => true, 'userList' => ['userList' => $this->list($account, $id)]], $copy->parts['hide_from'] ?? []);

        return [...array_map(fn (string $name) => ['location' => ['geoTargetConstant' => $name]], $this->places($account, $who['locations'] ?? [])), ...$languages, ...$hidden];
    }

    /** What people search for. Age and gender work the other way round here: Google wants to hear who to leave out. */
    private function whatAndAge(Integration $account, PlatformCampaign $copy): array
    {
        $who = $copy->campaign->audience;
        [$from, $to] = array_map(intval(...), explode('-', $who['age'] ?? '18-65'));
        $others = array_filter(self::AGES, fn (array $group) => $group[1] < $from || ($to < 65 && $group[0] >= $to));
        $gender = ['men' => 'FEMALE', 'women' => 'MALE'][$who['gender'] ?? 'all'] ?? null;

        return [
            ...array_map(fn (string $words) => ['status' => 'ENABLED', 'keyword' => ['text' => $words, 'matchType' => 'PHRASE']], $copy->campaign->creative['keywords'] ?? []),
            ...array_map(fn (string $id) => ['status' => 'ENABLED', 'userList' => ['userList' => $this->list($account, $id)]], $copy->parts['show_to'] ?? []),
            ...array_map(fn (string $group) => ['negative' => true, 'ageRange' => ['type' => "AGE_RANGE_{$group}"]], array_keys($others)),
            ...($gender ? [['negative' => true, 'gender' => ['type' => $gender]]] : []),
        ];
    }

    /** @return array<int, string> Google's names of the places, the ones at home first. No place means the whole country. */
    private function places(Integration $account, array $names): array
    {
        $home = agency()->country;
        $ask = fn (array $names, array $more) => collect($this->api->ads($account, 'geoTargetConstants:suggest', ['locale' => 'en', 'locationNames' => ['names' => $names]] + $more)['geoTargetConstantSuggestions'] ?? [])
            ->sortByDesc(fn (array $row) => (int) ($row['reach'] ?? 0))->groupBy('searchTerm');
        if ($names === []) {
            $names = [locale_get_display_region("-{$home}", 'en')];
        }

        // Google takes 25 names at a time.
        return collect($names)->chunk(25)->flatMap(function ($some) use ($ask, $home) {
            $some = $some->values()->all();
            $here = $ask($some, ['countryCode' => $home]);
            $missing = array_values(array_filter($some, fn (string $name) => ! isset($here[$name])));
            $abroad = $missing === [] ? collect() : $ask($missing, []);

            return array_map(fn (string $name) => ($here[$name] ?? $abroad[$name] ?? null)?->first()['geoTargetConstant']['resourceName']
                ?? throw new AdFailed("Google does not know the place \"{$name}\". Write it another way or take it out."), $some);
        })->unique()->values()->all();
    }

    /** @return array<int, string> */
    private function languages(Integration $account, PlatformCampaign $copy, array $names): array
    {
        if ($names === []) {
            return [];
        }
        $known = collect($this->api->search($account, 'SELECT language_constant.resource_name, language_constant.name FROM language_constant WHERE language_constant.targetable = TRUE'))
            ->mapWithKeys(fn (array $row) => [Str::lower($row['languageConstant']['name']) => $row['languageConstant']['resourceName']]);
        $unknown = array_filter($names, fn (string $name) => ! $known->has(Str::lower($name)));
        $unknown && $copy->remark('Google does not know the language '.implode(', ', $unknown).', so the ad runs without it.');

        return array_values(array_filter(array_map(fn (string $name) => $known[Str::lower($name)] ?? null, $names)));
    }

    private function form(Integration $account, PlatformCampaign $copy): string
    {
        $customer = GoogleApi::customer($account);
        $creative = $copy->campaign->creative;
        $asset = "{$customer}/assets/-1";
        $answer = $this->api->ads($account, "{$customer}/googleAds:mutate", ['mutateOperations' => [
            $this->create('asset', ['resourceName' => $asset, 'name' => Str::limit($copy->campaign->name, 100, '')." {$copy->id}", 'finalUrls' => [LeadForm::page($copy->campaign)], 'leadFormAsset' => [
                'businessName' => Str::limit(agency()->name, 25, ''), 'headline' => Str::limit($creative['headlines'][0], 30, ''), 'description' => Str::limit($creative['text'] ?? $creative['texts'][0], 200, ''),
                'callToActionType' => self::BUTTONS[$creative['cta'] ?? ''] ?? 'GET_QUOTE', 'callToActionDescription' => 'We write back in a moment', 'privacyPolicyUrl' => agency()->setting('leads.privacy_url'),
                'fields' => array_map(fn (array $q) => ['inputType' => $q['google']], LeadForm::questions($copy->campaign)),
                'postSubmitHeadline' => 'Thank you', 'postSubmitDescription' => 'We will write to you in a moment.',
                'deliveryMethods' => [['webhook' => ['advertiserWebhookUrl' => route('webhooks.google-leads', $account->webhook_key), 'googleSecret' => $account->webhookToken(), 'payloadSchemaVersion' => '3']]],
            ]]),
            $this->create('campaignAsset', ['campaign' => "{$customer}/campaigns/{$copy->external_id}", 'asset' => $asset, 'fieldType' => 'LEAD_FORM']),
        ]]);

        return Str::afterLast((string) collect($answer['mutateOperationResponses'] ?? [])->collapse()->get('assetResult')['resourceName'], '/');
    }

    private function create(string $kind, array $values): array
    {
        return ["{$kind}Operation" => ['create' => $values]];
    }

    private function lines(array $texts): array
    {
        return array_map(fn (string $text) => ['text' => $text], $texts);
    }

    private function list(Integration $account, string $id): string
    {
        return GoogleApi::customer($account)."/userLists/{$id}";
    }
}
