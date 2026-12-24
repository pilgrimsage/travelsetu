<?php

namespace App\Services\Ads\Google;

use App\Models\AdAudience;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use App\Services\Ads\AdFailed;
use App\Services\Ads\AdPlatform;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Ads in Google search. Each agency connects with a service account of its own.
 *
 * Fields: https://developers.google.com/google-ads/api/docs/campaigns/search-campaigns/getting-started
 */
class GoogleAds implements AdPlatform
{
    /** What Google calls the reasons why a campaign shows little or nothing. */
    private const REASONS = [
        'HAS_ADS_DISAPPROVED' => 'Google did not approve the ad.', 'HAS_ADS_LIMITED_BY_POLICY' => 'Google shows the ad in fewer places because of its ad rules.',
        'NO_KEYWORDS' => 'It has no search words that are switched on.', 'KEYWORDS_PAUSED' => 'It has no search words that are switched on.',
        'NO_AD_GROUP_ADS' => 'It has no ad that is switched on.', 'AD_GROUP_ADS_PAUSED' => 'It has no ad that is switched on.',
        'NO_AD_GROUPS' => 'It has no ad group that is switched on.', 'AD_GROUPS_PAUSED' => 'It has no ad group that is switched on.',
        'SEARCH_VOLUME_LIMITED' => 'Very few people search for these words. Add wider ones.', 'BUDGET_CONSTRAINED' => 'The budget runs out before the day is over.',
        'BUDGET_MISCONFIGURED' => 'Something is wrong with its budget.', 'BIDDING_STRATEGY_MISCONFIGURED' => 'Something is wrong with its bidding.',
    ];

    public function __construct(private readonly GoogleApi $api, private readonly GoogleAdMaker $maker, private readonly GoogleData $data) {}

    public function check(Integration $account): array
    {
        $found = $this->api->search($account, 'SELECT customer.descriptive_name, customer.currency_code, customer.time_zone, customer.manager, customer.status FROM customer LIMIT 1')[0]['customer'] ?? [];
        if ($found['manager'] ?? false) {
            throw new AdFailed('This is a manager account. Type the ID of the account your ads run in, and put this one under Manager account ID.');
        }
        if (($found['status'] ?? 'ENABLED') !== 'ENABLED') {
            throw new AdFailed('This account is closed or suspended at Google. Open Google Ads to see why.');
        }

        return ['name' => (string) ($found['descriptiveName'] ?? 'Google Ads'), 'currency' => (string) ($found['currencyCode'] ?? ''), 'timezone' => (string) ($found['timeZone'] ?? 'UTC')];
    }

    /** Nothing to ask for here: the address for leads is part of each lead form. */
    public function listen(Integration $account): void {}

    public function campaigns(Integration $account): array
    {
        $rows = $this->api->search($account, 'SELECT campaign.id, campaign.name, campaign.primary_status, campaign.primary_status_reasons, campaign.start_date_time, campaign.end_date_time, campaign_budget.resource_name, campaign_budget.amount_micros, campaign_budget.total_amount_micros, campaign_budget.explicitly_shared FROM campaign WHERE campaign.status != \'REMOVED\'');
        $isRefused = fn (array $row) => in_array('HAS_ADS_DISAPPROVED', $row['campaign']['primaryStatusReasons'] ?? [], true);
        $why = array_filter($rows, $isRefused) === [] ? [] : $this->refusals($account);

        return array_map(function (array $row) use ($why) {
            $campaign = $row['campaign'];
            $budget = $row['campaignBudget'] ?? [];
            [$status, $note] = $this->state($campaign, $why[$campaign['id']] ?? null);
            $end = substr($campaign['endDateTime'] ?? '', 0, 10);

            return [
                'id' => (string) $campaign['id'], 'name' => (string) $campaign['name'], 'goal' => 'Leads', 'status' => $status, 'note' => $note,
                'daily' => $this->amount($budget['amountMicros'] ?? null), 'total' => $this->amount($budget['totalAmountMicros'] ?? null),
                // A campaign without an end has a day far in the future.
                'starts_on' => substr($campaign['startDateTime'] ?? '', 0, 10) ?: null, 'ends_on' => $end === '' || $end > '2036' ? null : $end,
                'parts' => isset($budget['resourceName']) ? ['budget' => $budget['resourceName'], 'shares_budget' => $budget['explicitlyShared'] ?? false] : [],
            ];
        }, $rows);
    }

    public function numbers(Integration $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_map(fn (array $row) => [
            'campaign' => (string) $row['campaign']['id'], 'date' => $row['segments']['date'], 'spend' => (float) $this->amount($row['metrics']['costMicros'] ?? 0),
            'impressions' => (int) ($row['metrics']['impressions'] ?? 0), 'clicks' => (int) ($row['metrics']['clicks'] ?? 0), 'leads' => (int) round($row['metrics']['conversions'] ?? 0),
        ], $this->api->search($account, "SELECT campaign.id, segments.date, metrics.cost_micros, metrics.impressions, metrics.clicks, metrics.conversions FROM campaign WHERE segments.date BETWEEN '{$from->toDateString()}' AND '{$to->toDateString()}'"));
    }

    public function publish(Integration $account, PlatformCampaign $copy): void
    {
        $this->maker->make($account, $copy);
        $this->resume($account, $copy);
    }

    public function pause(Integration $account, PlatformCampaign $copy): void
    {
        $this->update($account, $copy, 'status', ['status' => 'PAUSED']);
    }

    public function resume(Integration $account, PlatformCampaign $copy): void
    {
        $this->update($account, $copy, 'status', ['status' => 'ENABLED']);
    }

    public function change(Integration $account, PlatformCampaign $copy, array $to): void
    {
        if (isset($to['daily']) || isset($to['total'])) {
            if ($copy->parts['shares_budget'] ?? false) {
                throw new AdFailed('This campaign shares its budget with others. Change it in Google Ads.');
            }
            $budget = $copy->parts['budget'] ?? throw new AdFailed('Google has not told us about the budget of this campaign yet. Try again in half an hour.');
            $this->api->ads($account, GoogleApi::customer($account).'/campaignBudgets:mutate', ['operations' => [[
                'update' => ['resourceName' => $budget] + GoogleAdMaker::money($to['daily'] ?? null, $to['total'] ?? null), 'updateMask' => isset($to['daily']) ? 'amount_micros' : 'total_amount_micros',
            ]]]);
        }
        if (isset($to['ends_on'])) {
            $this->update($account, $copy, 'end_date_time', ['endDateTime' => "{$to['ends_on']} 23:59:59"]);
        }
    }

    public function sendAudience(Integration $account, AdAudience $audience, array $rows): void
    {
        $this->data->sendAudience($account, $audience, $rows);
    }

    public function checkAudience(Integration $account, AdAudience $audience): void
    {
        $this->data->checkAudience($account, $audience);
    }

    /** Google stopped making these lists. It finds similar people by itself. */
    public function findsAlike(): bool
    {
        return false;
    }

    public function makeAlike(Integration $account, AdAudience $alike, AdAudience $like): void
    {
        throw new AdFailed('Google has no lists of similar people.');
    }

    public function leads(Integration $account, CarbonImmutable $since): iterable
    {
        $data = 'lead_form_submission_data';
        $rows = $this->api->search($account, "SELECT {$data}.id, {$data}.campaign, {$data}.asset, {$data}.gclid, {$data}.submission_date_time, {$data}.lead_form_submission_fields, {$data}.custom_lead_form_submission_fields FROM {$data} WHERE {$data}.submission_date_time >= '{$since->subDay()->toDateString()}'");
        foreach ($rows as $row) {
            $lead = $row['leadFormSubmissionData'];
            if (CarbonImmutable::parse($lead['submissionDateTime'])->gte($since)) {
                yield [
                    'id' => (string) $lead['id'], 'campaign' => $this->idIn($lead['campaign'] ?? null), 'ad' => null, 'form' => $this->idIn($lead['asset'] ?? null), 'click' => $lead['gclid'] ?? null, 'via' => 'google', 'at' => $lead['submissionDateTime'], 'is_test' => false,
                    'answers' => collect($lead['leadFormSubmissionFields'] ?? [])->pluck('fieldValue', 'fieldType')->merge(collect($lead['customLeadFormSubmissionFields'] ?? [])->pluck('fieldValue', 'questionText'))->all(),
                ];
            }
        }
    }

    /**
     * What Google posts to our address the moment somebody sends the form.
     *
     * Docs: https://developers.google.com/google-ads/webhook/docs/implementation
     */
    public static function leadFrom(array $sent): array
    {
        $id = fn (string $key) => filled($sent[$key] ?? null) ? (string) $sent[$key] : null;

        return [
            'id' => (string) $id('lead_id'), 'campaign' => $id('campaign_id'), 'ad' => $id('creative_id'), 'form' => $id('form_id'), 'click' => $id('gcl_id'), 'via' => 'google', 'at' => $id('lead_submit_time'), 'is_test' => (bool) ($sent['is_test'] ?? false),
            'answers' => collect($sent['user_column_data'] ?? [])->mapWithKeys(fn (array $column) => [(string) ($column['column_id'] ?? $column['column_name'] ?? '') => (string) ($column['string_value'] ?? '')])->all(),
        ];
    }

    public function campaignOf(Integration $account, string $adId): ?string
    {
        return null;
    }

    public function report(Integration $account, Lead $lead, string $step): bool
    {
        return $step === 'booked' && $this->data->sendBooking($account, $lead);
    }

    public function link(PlatformCampaign $copy): string
    {
        return "https://ads.google.com/aw/campaigns?__e={$copy->account_id}";
    }

    private function update(Integration $account, PlatformCampaign $copy, string $field, array $values): void
    {
        $customer = GoogleApi::customer($account);
        $this->api->ads($account, "{$customer}/campaigns:mutate", ['operations' => [['update' => ['resourceName' => "{$customer}/campaigns/{$copy->external_id}"] + $values, 'updateMask' => $field]]]);
    }

    /** @return array{0: string, 1: ?string} our word for how a campaign is doing, and the reason */
    private function state(array $campaign, ?string $refusal): array
    {
        $reasons = $campaign['primaryStatusReasons'] ?? [];
        $words = collect($reasons)->map(fn (string $reason) => self::REASONS[$reason] ?? null)->filter()->unique()->implode(' ') ?: null;

        return match ($campaign['primaryStatus'] ?? 'UNKNOWN') {
            'PAUSED' => ['paused', null],
            'ENDED', 'REMOVED' => ['ended', null],
            'MISCONFIGURED' => ['stopped', $words ?? 'Something is missing. Open Google Ads to see it.'],
            'NOT_ELIGIBLE' => match (true) {
                in_array('HAS_ADS_DISAPPROVED', $reasons, true) => ['refused', $refusal ?? self::REASONS['HAS_ADS_DISAPPROVED']],
                in_array('MOST_ADS_UNDER_REVIEW', $reasons, true) => ['review', null],
                default => ['stopped', $words ?? 'It is not showing. Open Google Ads to see why.'],
            },
            default => ['active', $words],
        };
    }

    /** @return array<string, string> why ads were not approved, by campaign id */
    private function refusals(Integration $account): array
    {
        return collect($this->api->search($account, "SELECT campaign.id, ad_group_ad.policy_summary.policy_topic_entries FROM ad_group_ad WHERE ad_group_ad.policy_summary.approval_status = 'DISAPPROVED' AND ad_group_ad.status != 'REMOVED' AND campaign.status != 'REMOVED'"))
            ->groupBy('campaign.id')->map(function ($rows) {
                $rules = $rows->flatMap(fn (array $row) => array_column($row['adGroupAd']['policySummary']['policyTopicEntries'] ?? [], 'topic'))->unique()->map(fn (string $topic) => Str::ucfirst(Str::lower(str_replace('_', ' ', $topic))));

                return Str::limit('Google did not approve the ad. '.($rules->isEmpty() ? 'Open Google Ads to see why.' : 'Its reason: '.$rules->implode(', ').'.'), 480);
            })->all();
    }

    /** Google counts in millionths of a rupee. */
    private function amount(string|int|null $micros): ?float
    {
        return $micros === null ? null : round((int) $micros / GoogleAdMaker::MICROS, 2);
    }

    /** "customers/1/campaigns/22" is campaign 22. */
    private function idIn(?string $name): ?string
    {
        return $name === null ? null : Str::afterLast($name, '/');
    }
}
