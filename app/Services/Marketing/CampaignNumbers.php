<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Lead;
use App\Support\DateRange;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * What each campaign cost and what it brought. Spend comes from campaign_stats,
 * everything else is counted from the leads that carry the campaign.
 */
class CampaignNumbers
{
    /** @return Collection<int, array{spend: float, impressions: int, clicks: int, leads: int, replied: int, quoted: int, bookings: int, revenue: float, cost_per_lead: ?float, cost_per_booking: ?float, return: ?float, conversion: ?int}> keyed by campaign id */
    public function byCampaign(DateRange $range): Collection
    {
        $spend = $range->onDate(CampaignStat::query(), 'date')->groupBy('campaign_id')
            ->selectRaw('campaign_id, sum(spend) as spend, sum(impressions) as impressions, sum(clicks) as clicks')->toBase()->get()->keyBy('campaign_id');
        $leads = $range->onTime(Lead::query()->whereNotNull('campaign_id'), 'created_at')->groupBy('campaign_id')
            ->selectRaw('campaign_id, count(*) as leads, count(last_inbound_at) as replied, count(quoted_amount) as quoted, count(won_at) as bookings, coalesce(sum(case when won_at is not null then booked_amount end), 0) as revenue')
            ->toBase()->get()->keyBy('campaign_id');

        return $spend->keys()->merge($leads->keys())->unique()->mapWithKeys(fn ($id) => [$id => $this->ratios([
            'spend' => (float) ($spend[$id]->spend ?? 0), 'impressions' => (int) ($spend[$id]->impressions ?? 0), 'clicks' => (int) ($spend[$id]->clicks ?? 0),
            'leads' => (int) ($leads[$id]->leads ?? 0), 'replied' => (int) ($leads[$id]->replied ?? 0), 'quoted' => (int) ($leads[$id]->quoted ?? 0),
            'bookings' => (int) ($leads[$id]->bookings ?? 0), 'revenue' => (float) ($leads[$id]->revenue ?? 0),
        ])]);
    }

    /**
     * How one campaign did lately, for the rules that judge it. Null while it
     * is too early: it was just connected, or a person has just switched it on
     * again. Bookings count on the day they were made, not when the lead came.
     *
     * @return ?array{spend: float, leads: int, bookings: int, cost_per_lead: ?float, cost_per_booking: ?float}
     */
    public function lately(Campaign $campaign, ?int $days = null): ?array
    {
        $today = agency()->today();
        if ($campaign->judged_from?->gt($today)) {
            return null;
        }
        $first = $days === null ? null : $today->subDays($days - 1);
        $from = $campaign->judged_from && (! $first || $campaign->judged_from->gt($first)) ? $campaign->judged_from : $first;
        $since = $from ? agency()->localTime($from->toDateString()) : null;

        $stats = CampaignStat::query()->where('campaign_id', $campaign->id)->when($from, fn ($q) => $q->where('date', '>=', $from))->selectRaw('coalesce(sum(spend), 0) as spend, coalesce(sum(leads), 0) as leads')->toBase()->first();
        $leads = Lead::query()->where('campaign_id', $campaign->id)->when($since, fn ($q) => $q->where('created_at', '>=', $since))->count();
        $bookings = Lead::query()->where('campaign_id', $campaign->id)->whereNotNull('won_at')->when($since, fn ($q) => $q->where('won_at', '>=', $since))->count();

        // An ad must not look bad because some of its leads did not reach us, so the platform's own count is used when it is higher.
        return Arr::only($this->ratios(['spend' => (float) $stats->spend, 'leads' => max($leads, (int) $stats->leads), 'bookings' => $bookings, 'revenue' => 0.0]), ['spend', 'leads', 'bookings', 'cost_per_lead', 'cost_per_booking']);
    }

    public function empty(): array
    {
        return $this->ratios(['spend' => 0.0, 'impressions' => 0, 'clicks' => 0, 'leads' => 0, 'replied' => 0, 'quoted' => 0, 'bookings' => 0, 'revenue' => 0.0]);
    }

    /** @param iterable<int, array> $rows */
    public function total(iterable $rows): array
    {
        $rows = collect($rows);

        return $this->ratios(collect(['spend', 'impressions', 'clicks', 'leads', 'replied', 'quoted', 'bookings', 'revenue'])->mapWithKeys(fn ($key) => [$key => $rows->sum($key)])->all());
    }

    /** Every source of leads, paid or not, with what it brought. */
    public function bySource(DateRange $range): array
    {
        $spend = $range->onDate(CampaignStat::query()->join('campaigns', 'campaigns.id', '=', 'campaign_stats.campaign_id'), 'campaign_stats.date')
            ->groupBy('campaigns.name')->selectRaw('campaigns.name, sum(campaign_stats.spend) as spend')->toBase()->pluck('spend', 'name');

        return $range->onTime(Lead::query(), 'created_at')->groupBy('source')
            ->selectRaw("coalesce(source, 'Unknown') as source, min(channel) as channel, count(*) as leads, count(won_at) as bookings, coalesce(sum(case when won_at is not null then booked_amount end), 0) as revenue")
            ->orderByDesc('leads')->limit(20)->toBase()->get()->map(fn ($row) => [
                'source' => $row->source, 'channel' => $row->channel, 'leads' => (int) $row->leads, 'bookings' => (int) $row->bookings,
                'conversion' => (int) round($row->bookings / $row->leads * 100), 'spend' => (float) ($spend[$row->source] ?? 0), 'revenue' => (float) $row->revenue,
            ])->all();
    }

    /** Plain sentences worked out from the figures. No AI is involved. */
    public function insights(Collection $campaigns, Collection $numbers, array $total): array
    {
        $money = fn (float $amount) => agency()->money(round($amount));
        $lines = [];
        if ($total['spend'] > 0) {
            $lines[] = "Ad spend of {$money($total['spend'])} brought {$total['leads']} leads and {$total['bookings']} bookings, a return of {$total['return']} times.";
        }
        $paid = $campaigns->map(fn (Campaign $c) => ['name' => $c->name] + ($numbers[$c->id] ?? $this->empty()))->where('spend', '>', 0);
        $withLeads = $paid->where('leads', '>', 0)->sortBy('cost_per_lead')->values();
        if ($cheap = $withLeads->first()) {
            $lines[] = "{$cheap['name']} is the cheapest at {$money($cheap['cost_per_lead'])} for each lead.";
        }
        if ($withLeads->count() > 1 && $dear = $withLeads->last()) {
            $lines[] = "{$dear['name']} is the most expensive at {$money($dear['cost_per_lead'])} for each lead.";
        }
        foreach ($paid->where('leads', 0)->take(3) as $none) {
            $lines[] = "{$none['name']} spent {$money($none['spend'])} and brought no leads.";
        }

        return $lines;
    }

    private function ratios(array $row): array
    {
        return $row + [
            'cost_per_lead' => $row['leads'] && $row['spend'] ? round($row['spend'] / $row['leads'], 2) : null,
            'cost_per_booking' => $row['bookings'] && $row['spend'] ? round($row['spend'] / $row['bookings'], 2) : null,
            'return' => $row['spend'] > 0 ? round($row['revenue'] / $row['spend'], 1) : null,
            'conversion' => $row['leads'] ? (int) round($row['bookings'] / $row['leads'] * 100) : null,
        ];
    }
}
