<?php

namespace App\Services\Ads;

use App\Models\AdAudience;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\PlatformCampaign;
use Carbon\CarbonImmutable;

/**
 * Stands in for an ad platform while an agency practises. Ads are looked at,
 * then they show, cost money and get clicks, all inside TravelSetu.
 */
class SandboxAds implements AdPlatform
{
    private const REVIEW_MINUTES = 10;

    /** A real list has to be this long too. */
    private const SMALLEST = 100;

    public function check(Integration $account): array
    {
        return ['name' => 'Practice account', 'currency' => agency()->currency, 'timezone' => agency()->timezone];
    }

    public function listen(Integration $account): void {}

    public function campaigns(Integration $account): array
    {
        return $this->copies($account)->map(fn (PlatformCampaign $copy) => [
            'id' => $copy->external_id, 'name' => $copy->campaign->name, 'goal' => 'Leads', 'status' => $this->status($copy), 'note' => null, 'daily' => $copy->budget_daily, 'total' => $copy->budget_total,
            'starts_on' => $copy->campaign->starts_on?->toDateString(), 'ends_on' => $copy->campaign->ends_on?->toDateString(), 'parts' => [],
        ])->all();
    }

    /** Only today, and only for ads that show. Each look at the account adds to it, as on a real platform. */
    public function numbers(Integration $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $now = agency()->now();

        return $this->copies($account)->where('status', 'active')->map(function (PlatformCampaign $copy) use ($now) {
            // The same number all day long, and another one tomorrow.
            $luck = crc32($copy->external_id.$now->toDateString()) % 100 / 100;
            $days = max(1, ($copy->campaign->starts_on ?? $now)->diffInDays($copy->campaign->ends_on ?? $now) + 1);
            $spend = round(($copy->budget_daily ?? $copy->budget_total / $days) * (0.85 + 0.15 * $luck) * ($now->secondsSinceMidnight() / 86400), 2);
            $seen = (int) ($spend * (5 + 3 * $luck));

            return [
                'campaign' => $copy->external_id, 'date' => $now->toDateString(), 'spend' => $spend, 'impressions' => $seen, 'clicks' => (int) ($seen * (0.012 + 0.01 * $luck)),
                'leads' => Lead::query()->where('campaign_id', $copy->campaign_id)->where('created_at', '>=', $now->startOfDay()->utc())->count(),
            ];
        })->values()->all();
    }

    public function publish(Integration $account, PlatformCampaign $copy): void
    {
        $copy->update(['external_id' => "practice-{$copy->id}", 'parts' => ['on_at' => now()->toIso8601String()] + $copy->parts]);
    }

    public function pause(Integration $account, PlatformCampaign $copy): void {}

    public function resume(Integration $account, PlatformCampaign $copy): void {}

    public function change(Integration $account, PlatformCampaign $copy, array $to): void {}

    public function sendAudience(Integration $account, AdAudience $audience, array $rows): void
    {
        $audience->external_id ??= "practice-{$audience->kind}-{$audience->group}";
    }

    public function checkAudience(Integration $account, AdAudience $audience): void
    {
        $audience->fill($audience->people >= self::SMALLEST ? ['status' => 'ready', 'note' => null] : ['status' => 'small', 'note' => 'A real ad account needs at least 100 people it can find.']);
    }

    public function findsAlike(): bool
    {
        return true;
    }

    public function makeAlike(Integration $account, AdAudience $alike, AdAudience $like): void
    {
        $alike->external_id = "practice-{$alike->kind}-{$alike->group}";
    }

    /** None come by themselves. A button on the campaign sends one. */
    public function leads(Integration $account, CarbonImmutable $since): iterable
    {
        return [];
    }

    public function campaignOf(Integration $account, string $adId): ?string
    {
        return null;
    }

    public function report(Integration $account, Lead $lead, string $step): bool
    {
        return false;
    }

    public function link(PlatformCampaign $copy): ?string
    {
        return null;
    }

    private function status(PlatformCampaign $copy): string
    {
        return match (true) {
            (bool) $copy->campaign->ends_on?->lt(agency()->today()) => 'ended',
            $copy->status !== 'review' => $copy->status,
            default => CarbonImmutable::parse($copy->parts['on_at'] ?? 'now')->addMinutes(self::REVIEW_MINUTES)->isPast() ? 'active' : 'review',
        };
    }

    private function copies(Integration $account)
    {
        return PlatformCampaign::query()->with('campaign')->made()->where('provider', $account->provider)->where('is_practice', true)->orderBy('id')->get();
    }
}
