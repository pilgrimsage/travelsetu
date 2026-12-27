<?php

namespace App\Services\Reports;

use App\Models\AiService;
use App\Models\AiUsage;
use App\Models\Campaign;
use App\Models\Message;
use App\Services\Marketing\CampaignNumbers;
use App\Support\DateRange;

/**
 * What AI and ads cost, and what a booking costs. AI cost is counted per use at
 * the agency's own rate. Sandbox use costs nothing.
 */
class SpendSheet
{
    public function __construct(private readonly CampaignNumbers $campaigns) {}

    public function build(DateRange $range): array
    {
        $usage = $range->onTime(AiUsage::query(), 'created_at')->toBase()->groupBy('service')
            ->selectRaw("service, sum(units) as units, sum(cost) as cost, sum(input_tokens) as input, sum(output_tokens) as output, sum(case when vendor = 'sandbox' then units end) as sandbox")->get()->keyBy('service');
        $services = AiService::query()->orderBy('id')->get()->map(fn (AiService $service) => [
            'key' => $service->key, 'label' => $service->label, 'use' => $service->use, 'vendor' => $service->vendor, 'model' => $service->model, 'rate' => $service->rate, 'unit' => $service->unit,
            'is_live' => $service->isLive(), 'units' => (float) ($usage[$service->key]->units ?? 0), 'sandbox_units' => (float) ($usage[$service->key]->sandbox ?? 0),
            'cost' => round((float) ($usage[$service->key]->cost ?? 0), 2), 'tokens' => (int) (($usage[$service->key]->input ?? 0) + ($usage[$service->key]->output ?? 0)),
        ]);

        $numbers = $this->campaigns->byCampaign($range);
        $ads = Campaign::query()->withTrashed()->whereIn('id', $numbers->keys())->orWhere('status', 'active')->get()
            ->map(fn (Campaign $campaign) => ['id' => $campaign->id, 'name' => $campaign->name, 'platform' => $campaign->platform, 'status' => $campaign->status] + ($numbers[$campaign->id] ?? $this->campaigns->empty()))
            ->sortByDesc('spend')->values();
        $total = $this->campaigns->total($ads);
        $ai = round($services->sum('cost'), 2);

        return [
            'services' => $services->all(), 'ads' => $ads->all(), 'ai_total' => $ai, 'ads_total' => $total['spend'], 'total' => round($ai + $total['spend'], 2),
            'bookings' => $total['bookings'], 'cost_per_booking' => $total['bookings'] ? round(($ai + $total['spend']) / $total['bookings']) : null,
            'active_campaigns' => $ads->where('status', 'active')->count(),
            'work' => [
                'ai_messages' => $range->onTime(Message::query()->where('author', 'ai')->real(), 'created_at')->count(),
                'reminders' => $range->onTime(Message::query()->where('author', 'system')->real(), 'created_at')->count(),
            ],
        ];
    }
}
