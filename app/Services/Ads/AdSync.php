<?php

namespace App\Services\Ads;

use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use App\Services\Connections\Connector;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * A look at every connected ad account, twice an hour: how the campaigns are
 * doing, what they cost, and who filled in a form.
 */
class AdSync
{
    /** Days of numbers to read the first time. */
    private const FIRST = 90;

    /** Platforms still correct what they said about the last days. */
    private const RECENT = 7;

    /** A booking later than this does not teach the platform anything any more. */
    private const REPORT_DAYS = 90;

    private const PATIENCE_HOURS = 6;

    /** After this many refusals something is wrong with the settings, not with the lead. */
    private const MOST_REFUSALS = 3;

    public function __construct(
        private readonly AdPlatforms $platforms,
        private readonly AdDesk $desk,
        private readonly AdLeads $leads,
        private readonly AdAudiences $audiences,
        private readonly Connector $connector,
    ) {}

    /** @param bool $isAsked A person pressed the button, so the customer groups are compared too */
    public function run(bool $isAsked = false): void
    {
        foreach ($this->platforms->accounts() as $account) {
            $started = now();
            try {
                $this->readCampaigns($account, $started);
            } catch (AdFailed $e) {
                // A platform that is busy for a moment is no news. When it lasts, it is. For anything else the
                // keys are tried once more, because then the connection itself may be broken.
                $isNews = $e->canRetry
                    ? CarbonImmutable::parse($account->config['synced_at'] ?? $account->checked_at ?? 'now')->lt(now()->subHours(self::PATIENCE_HOURS))
                    : $this->connector->check($account) === null;
                $isNews && $account->update(['last_error' => Str::limit($e->getMessage(), 480)]);

                continue;
            }

            $problems = [];
            foreach ([$this->readLeads(...), fn (Integration $account) => $this->audiences->run($account, $isAsked), $this->reportBookings(...)] as $step) {
                try {
                    $step($account);
                } catch (AdFailed $e) {
                    $e->canRetry || $problems[] = $e->getMessage();
                }
            }
            $account->remember('synced_at', $started->toIso8601String());
            $account->update(['last_error' => $problems ? Str::limit($problems[0], 480) : null]);
        }
    }

    private function readCampaigns(Integration $account, CarbonInterface $started): void
    {
        $driver = $this->platforms->driver($account);
        // Days as the ad account counts them.
        $today = CarbonImmutable::now($account->config['timezone'] ?? agency()->timezone)->startOfDay();
        $last = $account->config['synced_at'] ?? null;
        $from = $last ? $today->subDays(self::RECENT - 1)->min(CarbonImmutable::parse($last)->setTimezone($today->timezone)->startOfDay()->subDay()) : $today->subDays(self::FIRST - 1);
        $numbers = collect($driver->numbers($account, $from->max($today->subDays(self::FIRST - 1)), $today))->groupBy('campaign');
        $rows = $driver->campaigns($account);

        // A plain collection: except() on a collection of models looks for ids.
        $copies = PlatformCampaign::query()->with('campaign.platforms')->made()->where('provider', $account->provider)->where('account_id', AdPlatforms::idOf($account))->get()->keyBy('external_id')->toBase();
        foreach ($rows as $row) {
            if ($copy = $copies->get($row['id'])) {
                $copy->campaign->trashed() || $this->update($copy, $row, $started);
            } elseif ($copy = $this->import($account, $row, $numbers->get($row['id'], collect()))) {
                $copies[$row['id']] = $copy;
            }
        }
        // What is not in the list any more was deleted there.
        $copies->except(array_column($rows, 'id'))->reject(fn (PlatformCampaign $copy) => in_array($copy->status, ['waiting', 'failed', 'ended'], true))
            ->each(fn (PlatformCampaign $copy) => $copy->update(['status' => 'ended', 'note' => 'It was deleted in '.AdPlatforms::MANAGERS[$account->provider].'.', 'parts' => ['gone' => true] + $copy->parts]));

        $this->saveNumbers($copies, $numbers);
        $copies->map->campaign->unique('id')->each(fn (Campaign $campaign) => $this->desk->settle($campaign->refresh()));
    }

    /**
     * A campaign that was made on the platform. Old ones that cost nothing any
     * more are left where they are.
     */
    private function import(Integration $account, array $row, Collection $days): ?PlatformCampaign
    {
        $isOn = in_array($row['status'], ['active', 'review', 'refused', 'stopped'], true);
        if (! $isOn && $days->sum('spend') <= 0) {
            return null;
        }

        $channels = array_keys(AdPlatforms::CHANNELS, $account->provider, true);
        // One that the agency planned here and then made on the platform by hand has the same name.
        $campaign = Campaign::query()->whereRaw('lower(name) = lower(?)', [$row['name']])->where('status', '<>', 'draft')->whereDoesntHave('platforms', fn ($q) => $q->where('provider', $account->provider))
            ->get()->first(fn (Campaign $campaign) => array_intersect($campaign->channels, $channels) !== [])
            ?? Campaign::query()->create([
                'name' => Str::limit($row['name'], 120, ''), 'type' => "{$row['goal']} Campaign", 'platform' => $channels[0], 'channels' => $channels, 'status' => $isOn ? 'active' : ($row['status'] === 'ended' ? 'completed' : 'paused'),
                'budget_daily' => $row['daily'], 'budget_total' => $row['total'], 'starts_on' => $row['starts_on'] ?? $days->min('date'), 'ends_on' => $row['ends_on'],
            ]);
        $copy = $campaign->platforms()->create([
            'provider' => $account->provider, 'account_id' => AdPlatforms::idOf($account), 'external_id' => $row['id'], 'status' => $row['status'], 'note' => $row['note'],
            'budget_daily' => $row['daily'], 'budget_total' => $row['total'], 'parts' => ['name' => $row['name']] + $row['parts'], 'seen_at' => now(),
        ]);
        $this->leads->link($copy);
        // Nobody wants the rules to switch off an ad in the minute an account is connected.
        $campaign->update(['judged_from' => agency()->today()->addDay()]);

        return $copy->setRelation('campaign', $campaign);
    }

    private function update(PlatformCampaign $copy, array $row, CarbonInterface $started): void
    {
        // Still being made, or somebody changed it after we asked. The next look tells.
        if (in_array($copy->status, ['waiting', 'failed'], true) || $copy->updated_at->gt($started)) {
            return;
        }
        $campaign = $copy->campaign;
        $wasNamed = $copy->parts['name'] ?? null;
        foreach (['budget_daily' => $row['daily'], 'budget_total' => $row['total']] as $column => $amount) {
            if ($amount !== null && $amount !== $copy->{$column}) {
                $campaign->{$column} = $copy->{$column} === null ? $campaign->{$column} ?? $amount : round((float) $campaign->{$column} + $amount - $copy->{$column}, 2);
                $copy->{$column} = $amount;
            }
        }
        // A new name on the platform comes along, unless the agency gave it one of its own here.
        if (! $copy->isOurs() && $campaign->name === $wasNamed) {
            $campaign->name = Str::limit($row['name'], 120, '');
        }
        if ($row['ends_on'] !== null && $campaign->platforms()->count() === 1) {
            $campaign->ends_on = $row['ends_on'];
        }
        $campaign->save();
        $copy->fill(['status' => $row['status'], 'note' => $row['note'], 'seen_at' => now(), 'parts' => ['name' => $row['name']] + $row['parts'] + $copy->parts])->save();
    }

    private function saveNumbers(Collection $copies, Collection $numbers): void
    {
        foreach ($numbers as $id => $days) {
            $copy = $copies->get($id);
            if ($copy === null) {
                continue;
            }
            CampaignStat::query()->upsert($days->map(fn (array $day) => [
                'agency_id' => agency()->id, 'campaign_id' => $copy->campaign_id, 'platform_campaign_id' => $copy->id, 'date' => $day['date'], 'source' => $copy->is_practice ? 'sandbox' : 'platform',
                'spend' => $day['spend'], 'impressions' => $day['impressions'], 'clicks' => $day['clicks'], 'leads' => $day['leads'],
            ])->all(), ['campaign_id', 'date', 'platform_campaign_id'], ['spend', 'impressions', 'clicks', 'leads', 'updated_at']);

            // The platform knows better than what was typed in by hand, once it covers the whole campaign.
            if ($this->desk->byHand($copy->campaign) === []) {
                CampaignStat::query()->where('campaign_id', $copy->campaign_id)->whereNull('platform_campaign_id')->whereIn('date', $days->pluck('date'))->delete();
            }
        }
    }

    /** The platform tells us about each lead at once. This finds the ones whose message got lost. */
    private function readLeads(Integration $account): void
    {
        $since = CarbonImmutable::parse($account->config['synced_at'] ?? 'now')->subDay()->max(CarbonImmutable::parse($account->config['leads_from'] ?? 'now'));
        foreach ($this->platforms->driver($account)->leads($account, $since) as $found) {
            try {
                $this->leads->take($account, $found);
            } catch (Throwable $e) {
                // One odd lead must not hold up the rest.
                report($e);
            }
        }
    }

    /** Tell the platform which leads got a quote and which booked. It then shows the ad to more people like them. */
    private function reportBookings(Integration $account): void
    {
        $refusals = 0;
        $driver = $this->platforms->driver($account);
        $leads = Lead::query()->where('ad_trace->platform', $account->provider)->whereRaw("not jsonb_exists(ad_trace, 'is_practice')")->where('created_at', '>', now()->subDays(self::REPORT_DAYS))->orderBy('id')->get();
        foreach ($leads as $lead) {
            foreach (array_keys(array_filter(['new' => true, 'quoted' => $lead->quoted_amount !== null, 'booked' => $lead->won_at !== null])) as $step) {
                if (in_array($step, $lead->ad_trace['told'] ?? [], true)) {
                    continue;
                }
                try {
                    if ($driver->report($account, $lead, $step)) {
                        $lead->update(['ad_trace' => ['told' => [...($lead->ad_trace['told'] ?? []), $step]] + $lead->ad_trace]);
                    }
                } catch (AdFailed $e) {
                    if ($e->canRetry || ++$refusals === self::MOST_REFUSALS) {
                        throw $e;
                    }
                }
            }
        }
    }
}
