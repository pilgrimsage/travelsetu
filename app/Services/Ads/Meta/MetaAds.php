<?php

namespace App\Services\Ads\Meta;

use App\Models\AdAudience;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use App\Services\Ads\AdFailed;
use App\Services\Ads\AdPlatform;
use App\Services\Connections\PageNews;
use App\Support\ContactCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Ads on Facebook and Instagram. Each agency connects with its own Meta app,
 * so Meta does not have to review ours before its own ad account opens up.
 *
 * Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api
 */
class MetaAds implements AdPlatform
{
    private const GOALS = [
        'OUTCOME_LEADS' => 'Leads', 'OUTCOME_TRAFFIC' => 'Traffic', 'OUTCOME_ENGAGEMENT' => 'Engagement', 'OUTCOME_SALES' => 'Bookings', 'OUTCOME_AWARENESS' => 'Traffic',
        // From before 2023. Old campaigns still carry these.
        'LEAD_GENERATION' => 'Leads', 'MESSAGES' => 'Engagement', 'CONVERSIONS' => 'Bookings', 'LINK_CLICKS' => 'Traffic',
    ];

    private const LEAD_FIELDS = 'id,created_time,ad_id,campaign_id,form_id,platform,field_data';

    private const PEOPLE_AT_ONCE = 10000;

    /** What Meta hears about a lead. The names are ours, Meta takes any. */
    private const STEPS = ['new' => 'Lead', 'quoted' => 'Quote sent', 'booked' => 'Booked'];

    public function __construct(private readonly MetaGraph $graph, private readonly MetaAdMaker $maker) {}

    public function check(Integration $account): array
    {
        $found = $this->graph->get($account, MetaGraph::act($account), ['fields' => 'name,currency,timezone_name,account_status']);
        // 2 is switched off, 100 and 101 are closing and closed.
        if (in_array($found['account_status'] ?? 1, [2, 100, 101], true)) {
            throw new AdFailed('This ad account is closed or switched off at Meta. Open it in Ads Manager to see why.');
        }
        $this->graph->pageToken($account);

        return ['name' => (string) ($found['name'] ?? 'Ad account'), 'currency' => (string) ($found['currency'] ?? ''), 'timezone' => (string) ($found['timezone_name'] ?? 'UTC')];
    }

    /** Docs: https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-leadgen */
    public function listen(Integration $account): void
    {
        $this->graph->post($account, $account->credential('page_id').'/subscribed_apps', ['subscribed_fields' => PageNews::fieldsFor($account)], $this->graph->pageToken($account));
    }

    public function campaigns(Integration $account): array
    {
        $act = MetaGraph::act($account);
        $ads = collect($this->graph->all($account, "{$act}/ads", ['fields' => 'id,campaign_id,effective_status,ad_review_feedback,issues_info']))->groupBy('campaign_id');
        $rows = $this->graph->all($account, "{$act}/campaigns", ['fields' => 'id,name,objective,effective_status,daily_budget,lifetime_budget,start_time,stop_time,issues_info']);

        return array_map(function (array $row) use ($account, $ads) {
            $own = $ads[$row['id']] ?? collect();
            [$status, $note] = $this->state($row, $own);

            return [
                'id' => (string) $row['id'], 'name' => (string) $row['name'], 'goal' => self::GOALS[$row['objective'] ?? ''] ?? 'Leads', 'status' => $status, 'note' => $note,
                'daily' => $this->amount($account, $row['daily_budget'] ?? null), 'total' => $this->amount($account, $row['lifetime_budget'] ?? null),
                'starts_on' => $this->day($account, $row['start_time'] ?? null), 'ends_on' => $this->day($account, $row['stop_time'] ?? null, isEnd: true),
                'parts' => $own->isEmpty() ? [] : ['ads' => $own->pluck('id')->map(fn ($id) => (string) $id)->values()->all()],
            ];
        }, $rows);
    }

    public function numbers(Integration $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        // A month at a time: for longer, Meta answers that it is too much data.
        for ($start = $from; $start->lte($to); $start = $start->addDays(30)) {
            $until = $start->addDays(29)->min($to);
            foreach ($this->graph->all($account, MetaGraph::act($account).'/insights', [
                'level' => 'campaign', 'time_increment' => 1, 'time_range' => json_encode(['since' => $start->toDateString(), 'until' => $until->toDateString()]),
                'fields' => 'campaign_id,spend,impressions,clicks,actions',
            ]) as $row) {
                $did = collect($row['actions'] ?? [])->pluck('value', 'action_type');
                $rows[] = [
                    'campaign' => (string) $row['campaign_id'], 'date' => $row['date_start'], 'spend' => (float) ($row['spend'] ?? 0), 'impressions' => (int) ($row['impressions'] ?? 0), 'clicks' => (int) ($row['clicks'] ?? 0),
                    'leads' => (int) ($did['lead'] ?? 0) + (int) ($did['onsite_conversion.messaging_conversation_started_7d'] ?? 0),
                ];
            }
        }

        return $rows;
    }

    public function publish(Integration $account, PlatformCampaign $copy): void
    {
        $this->maker->make($account, $copy);
        $this->resume($account, $copy);
    }

    public function pause(Integration $account, PlatformCampaign $copy): void
    {
        $this->graph->post($account, (string) $copy->external_id, ['status' => 'PAUSED']);
    }

    public function resume(Integration $account, PlatformCampaign $copy): void
    {
        $this->graph->post($account, (string) $copy->external_id, ['status' => 'ACTIVE']);
    }

    public function change(Integration $account, PlatformCampaign $copy, array $to): void
    {
        $budget = $this->maker->budget($account, $to['daily'] ?? null, $to['total'] ?? null);
        if ($budget !== []) {
            if ($copy->budget_daily === null && $copy->budget_total === null) {
                throw new AdFailed('The budget of this campaign is set on its ad sets. Change it in Ads Manager.');
            }
            $this->graph->post($account, (string) $copy->external_id, $budget);
        }
        if (isset($to['ends_on'])) {
            $set = $copy->parts['ad_set'] ?? throw new AdFailed('This campaign was made in Ads Manager. Change its end date there.');
            $this->graph->post($account, $set, ['end_time' => $this->maker->endOf($account, CarbonImmutable::parse($to['ends_on']))]);
        }
    }

    /** Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api/audiences/reference/custom-audience/usersreplace */
    public function sendAudience(Integration $account, AdAudience $audience, array $rows): void
    {
        if ($audience->external_id === null) {
            $made = $this->graph->post($account, MetaGraph::act($account).'/customaudiences', [
                'name' => $audience->title(), 'subtype' => 'CUSTOM', 'customer_file_source' => 'USER_PROVIDED_ONLY', 'description' => 'Kept up to date by TravelSetu.',
            ]);
            $audience->fill(['external_id' => (string) $made['id']])->save();
        }

        $session = random_int(1, PHP_INT_MAX);
        $batches = array_chunk($rows, self::PEOPLE_AT_ONCE);
        foreach ($batches as $i => $batch) {
            $this->graph->post($account, "{$audience->external_id}/usersreplace", [
                'session' => ['session_id' => $session, 'batch_seq' => $i + 1, 'last_batch_flag' => $i === count($batches) - 1, 'estimated_num_total' => count($rows)],
                'payload' => ['schema' => ['EMAIL', 'PHONE', 'FN', 'LN'], 'data' => $batch],
            ]);
        }
    }

    public function checkAudience(Integration $account, AdAudience $audience): void
    {
        $state = $this->graph->get($account, (string) $audience->external_id, ['fields' => 'delivery_status'])['delivery_status'] ?? [];
        $audience->fill(match ((int) ($state['code'] ?? 0)) {
            200 => ['status' => 'ready', 'note' => null],
            300 => ['status' => 'small', 'note' => 'Meta needs at least 100 people it can find.'],
            default => ['note' => Str::limit((string) ($state['description'] ?? ''), 480) ?: null],
        });
    }

    public function findsAlike(): bool
    {
        return true;
    }

    /**
     * The closest 1% of people in the places the ad is shown.
     *
     * Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api/audiences/guides/lookalike-audiences
     */
    public function makeAlike(Integration $account, AdAudience $alike, AdAudience $like): void
    {
        $made = $this->graph->post($account, MetaGraph::act($account).'/customaudiences', [
            'name' => $alike->title(), 'subtype' => 'LOOKALIKE', 'origin_audience_id' => $like->external_id, 'lookalike_spec' => ['ratio' => 0.01],
        ]);
        $alike->external_id = (string) $made['id'];
    }

    public function leads(Integration $account, CarbonImmutable $since): iterable
    {
        $token = $this->graph->pageToken($account);
        $newer = json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $since->getTimestamp()]]);
        foreach ($this->graph->all($account, $account->credential('page_id').'/leadgen_forms', ['fields' => 'id,leads_count'], $token) as $form) {
            if (($form['leads_count'] ?? 0) > 0) {
                foreach ($this->graph->all($account, "{$form['id']}/leads", ['fields' => self::LEAD_FIELDS, 'filtering' => $newer], $token) as $row) {
                    yield $this->leadFrom($row);
                }
            }
        }
    }

    /**
     * One lead, by the id that Meta's message carries. The message itself does
     * not hold the answers.
     *
     * Docs: https://developers.facebook.com/documentation/ads-commerce/marketing-api/guides/lead-ads/retrieving
     */
    public function lead(Integration $account, string $id): array
    {
        return $this->leadFrom($this->graph->get($account, $id, ['fields' => self::LEAD_FIELDS], $this->graph->pageToken($account)));
    }

    public function campaignOf(Integration $account, string $adId): ?string
    {
        return $this->graph->get($account, $adId, ['fields' => 'campaign_id'])['campaign_id'] ?? null;
    }

    /** Docs: https://developers.facebook.com/documentation/ads-commerce/conversions-api/conversion-leads-integration/payload-specification */
    public function report(Integration $account, Lead $lead, string $step): bool
    {
        $dataset = $account->credential('dataset_id');
        $id = $lead->ad_trace['lead'] ?? null;
        if (blank($dataset) || blank($id)) {
            return false;
        }
        $this->graph->post($account, "{$dataset}/events", ['data' => [[
            'event_name' => self::STEPS[$step], 'event_time' => now()->getTimestamp(), 'action_source' => 'system_generated',
            'user_data' => array_filter(['lead_id' => (int) $id, 'em' => array_filter([ContactCode::email($lead->email)]), 'ph' => array_filter([ContactCode::phone($lead->phone_norm)])]),
            'custom_data' => ['event_source' => 'crm', 'lead_event_source' => 'TravelSetu'] + ($step === 'booked' && $lead->booked_amount ? ['value' => $lead->booked_amount, 'currency' => agency()->currency] : []),
        ]]]);

        return true;
    }

    public function link(PlatformCampaign $copy): string
    {
        return "https://adsmanager.facebook.com/adsmanager/manage/campaigns?act={$copy->account_id}&selected_campaign_ids={$copy->external_id}";
    }

    /** @return array{0: string, 1: ?string} our word for how a campaign is doing, and Meta's reason */
    private function state(array $row, Collection $ads): array
    {
        $has = fn (string ...$states) => $ads->first(fn (array $ad) => in_array($ad['effective_status'], $states, true));
        $isOver = isset($row['stop_time']) && CarbonImmutable::parse($row['stop_time'])->isPast();

        return match (true) {
            $isOver, in_array($row['effective_status'], ['DELETED', 'ARCHIVED'], true) => ['ended', null],
            $row['effective_status'] === 'PAUSED' => ['paused', null],
            $row['effective_status'] === 'WITH_ISSUES' => ['stopped', $this->problem($row)],
            $has('ACTIVE') !== null => ['active', null],
            $has('PENDING_REVIEW', 'IN_PROCESS', 'PREAPPROVED') !== null => ['review', null],
            $has('PENDING_BILLING_INFO') !== null => ['stopped', 'Add a way to pay in your ad account.'],
            $has('DISAPPROVED') !== null => ['refused', $this->reason($has('DISAPPROVED'))],
            $has('WITH_ISSUES') !== null => ['stopped', $this->problem($has('WITH_ISSUES'))],
            default => ['paused', 'None of its ads is switched on.'],
        };
    }

    private function problem(array $thing): string
    {
        $issue = $thing['issues_info'][0] ?? [];

        return Str::limit($issue['error_message'] ?? $issue['error_summary'] ?? 'Meta found a problem. Open Ads Manager to see it.', 480);
    }

    private function reason(array $ad): string
    {
        $said = collect($ad['ad_review_feedback']['global'] ?? [])->map(fn ($text, $rule) => is_string($text) ? "{$rule}: {$text}" : $rule)->implode(' ');

        return Str::limit('Meta did not approve the ad. '.($said ?: 'Open Ads Manager to see why.'), 480);
    }

    private function leadFrom(array $row): array
    {
        $answers = collect($row['field_data'] ?? [])->mapWithKeys(fn (array $field) => [(string) $field['name'] => implode(', ', $field['values'] ?? [])])->all();

        return [
            'id' => (string) $row['id'], 'campaign' => isset($row['campaign_id']) ? (string) $row['campaign_id'] : null, 'ad' => isset($row['ad_id']) ? (string) $row['ad_id'] : null, 'form' => isset($row['form_id']) ? (string) $row['form_id'] : null,
            'click' => null, 'via' => ($row['platform'] ?? 'fb') === 'ig' ? 'instagram' : 'facebook', 'at' => $row['created_time'] ?? null,
            // What Meta's own testing tool fills in.
            'is_test' => str_contains(implode(' ', $answers), '<test lead:'), 'answers' => $answers,
        ];
    }

    private function amount(Integration $account, ?string $units): ?float
    {
        return $units === null ? null : round((int) $units / $this->maker->unitsIn($account), 2);
    }

    /** The day where the ad account is. An end at midnight belongs to the day before. */
    private function day(Integration $account, ?string $moment, bool $isEnd = false): ?string
    {
        return $moment === null ? null : CarbonImmutable::parse($moment)->setTimezone($account->config['timezone'] ?? agency()->timezone)->subSeconds($isEnd ? 1 : 0)->toDateString();
    }
}
