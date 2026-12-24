<?php

namespace App\Services\Ads;

use App\Exceptions\UserFacing;
use App\Jobs\PublishCampaign;
use App\Models\AdAudience;
use App\Models\Campaign;
use App\Models\Integration;
use App\Models\PlatformCampaign;
use App\Services\Activity;
use App\Services\Marketing\Audiences;
use App\Support\Money;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What people and rules do with a campaign: launch it, pause it, change its
 * budget. Everything is done in the ad account first and written down here
 * after that, so TravelSetu never calls an ad off that still costs money.
 */
class AdDesk
{
    public function __construct(private readonly AdPlatforms $platforms, private readonly AdAudiences $audiences) {}

    /** Put the campaign in every connected ad account it is meant for. What failed before is tried again. */
    public function launch(Campaign $campaign): void
    {
        $share = max(1, count(self::accountsNeeded($campaign->channels)));
        foreach ($this->accountsFor($campaign) as $account) {
            $copy = $campaign->platforms()->firstOrNew(['provider' => $account->provider, 'account_id' => AdPlatforms::idOf($account)]);
            if ($copy->exists && $copy->status !== 'failed') {
                continue;
            }
            $copy->exists || $copy->fill([
                'is_practice' => $account->isSandbox(), 'parts' => ['ours' => true],
                'budget_daily' => $campaign->budget_daily ? Money::round($campaign->budget_daily / $share) : null, 'budget_total' => $campaign->budget_total ? Money::round($campaign->budget_total / $share) : null,
            ]);
            $copy->fill(['status' => 'waiting', 'note' => null])->save();
            PublishCampaign::dispatch($copy->id)->afterCommit();
        }
        $campaign->unsetRelation('platforms');
    }

    /** Make one copy in its ad account and switch it on. Called by the queue. */
    public function publish(PlatformCampaign $copy): void
    {
        if ($copy->status !== 'waiting' || $copy->campaign->trashed()) {
            return;
        }
        $account = $this->accountOf($copy) ?? throw new AdFailed('This ad account is not connected any more.');
        $driver = $this->platforms->driver($account);
        $this->choosePeople($account, $copy);
        $driver->publish($account, $copy);

        // Somebody may have paused it while it was being made.
        if ($copy->fresh()->status === 'waiting') {
            $copy->update(['status' => 'review', 'note' => null, 'seen_at' => now()]);
        } else {
            $driver->pause($account, $copy);
        }
    }

    public function failed(PlatformCampaign $copy, string $why): void
    {
        $copy->update(['status' => 'failed', 'note' => Str::limit($why, 480)]);
        Activity::log('campaign.failed', "{$copy->campaign->name} could not go on {$copy->place()}. {$why}", $copy->campaign);
        $this->settle($copy->campaign);
    }

    /** When an ad account says no, the campaign stays on here too and the person reads why. */
    public function pause(Campaign $campaign, string $reason): void
    {
        $this->each($campaign, PlatformCampaign::ALIVE, 'paused', fn (AdPlatform $driver, Integration $account, PlatformCampaign $copy) => $driver->pause($account, $copy));
        $campaign->update(['status' => 'paused', 'paused_reason' => Str::limit($reason, 250)]);
    }

    public function resume(Campaign $campaign): void
    {
        if ($campaign->ends_on?->lt(agency()->today())) {
            if ($campaign->platforms()->exists()) {
                throw new UserFacing('Its end date has passed. Choose a later one first.');
            }
            $campaign->ends_on = null;
        }
        foreach ($campaign->platforms()->whereNotNull('parts->gone')->get() as $copy) {
            $copy->isOurs() || throw new UserFacing('This campaign was deleted in '.AdPlatforms::MANAGERS[$copy->provider].'. Make a similar one.');
            $copy->update(['external_id' => null, 'status' => 'failed', 'parts' => ['ours' => true]]);
        }
        $this->each($campaign, ['paused', 'ended'], 'active', fn (AdPlatform $driver, Integration $account, PlatformCampaign $copy) => $driver->resume($account, $copy));
        // The rules start counting again tomorrow, or what was spent before would pause it again at once.
        $campaign->update(['status' => 'active', 'paused_reason' => null, 'judged_from' => agency()->today()->addDay(), 'starts_on' => $campaign->starts_on ?? agency()->today()]);
        // Last, because posting it may fail and pause the campaign again.
        $this->launch($campaign);
    }

    public function finish(Campaign $campaign): void
    {
        $this->each($campaign, PlatformCampaign::ALIVE, 'paused', fn (AdPlatform $driver, Integration $account, PlatformCampaign $copy) => $driver->pause($account, $copy));
        $campaign->update(['status' => 'completed', 'paused_reason' => null, 'ends_on' => agency()->today()]);
    }

    /** Its ads stop first. The rows stay, so the campaign does not come back from the ad account as a new one. */
    public function remove(Campaign $campaign): void
    {
        $this->each($campaign, PlatformCampaign::ALIVE, 'paused', fn (AdPlatform $driver, Integration $account, PlatformCampaign $copy) => $driver->pause($account, $copy));
        $campaign->delete();
    }

    /** A new budget or end date. The budget is shared out between the ad accounts as it was. */
    public function change(Campaign $campaign, ?float $budget, ?string $endsOn): void
    {
        $column = $campaign->budget_total !== null ? 'budget_total' : 'budget_daily';
        $old = $campaign->{$column};
        $isLater = $endsOn !== null && $endsOn !== $campaign->ends_on?->toDateString();
        $copies = $campaign->platforms()->made()->whereNotIn('status', ['failed'])->get()->filter(fn (PlatformCampaign $copy) => $this->accountOf($copy) !== null);
        if ($endsOn === null && $campaign->ends_on !== null && $copies->isNotEmpty()) {
            throw new UserFacing('An ad that has an end date can\'t go on without one. Choose a later day.');
        }
        if ($budget !== null && $old === null && $copies->isNotEmpty()) {
            throw new UserFacing('The budget of this campaign is set for each of its ad groups. Change it in '.AdPlatforms::MANAGERS[$copies->first()->provider].'.');
        }
        if ($budget === null && $old !== null && $copies->isNotEmpty()) {
            throw new UserFacing('An ad needs a budget. Pause the campaign when it should not cost anything.');
        }

        $reached = 0.0;
        $problems = $this->tryEach($copies, function (AdPlatform $driver, Integration $account, PlatformCampaign $copy) use ($column, $budget, $old, $isLater, $endsOn, &$reached) {
            $new = $budget !== null && $old && $copy->{$column} !== null && $budget !== $old ? Money::round($copy->{$column} * $budget / $old) : null;
            $to = array_filter([$column === 'budget_total' ? 'total' : 'daily' => $new, 'ends_on' => $isLater ? $endsOn : null]);
            if ($to !== []) {
                $driver->change($account, $copy, $to);
                $reached += $new === null ? 0 : $new - $copy->{$column};
                $new === null || $copy->update([$column => $new]);
            }
        });
        if ($problems !== []) {
            // Some may have changed before another one refused. The total here stays true.
            $reached && $campaign->update([$column => Money::round($old + $reached)]);
            throw new UserFacing(implode(' ', $problems));
        }
        $campaign->update([$column => $budget, 'ends_on' => $endsOn]);
        // One that waits in the queue was planned with the old budget.
        $campaign->platforms()->whereNull('external_id')->get()->each(fn (PlatformCampaign $copy) => $old && $budget && $copy->update([$column => Money::round($copy->{$column} * $budget / $old)]));
    }

    /** Bring the campaign in line with what its ad accounts say. */
    public function settle(Campaign $campaign): void
    {
        $copies = $campaign->platforms()->get()->filter(fn (PlatformCampaign $copy) => $this->accountOf($copy) !== null);
        if ($copies->isEmpty() || $campaign->trashed()) {
            return;
        }
        $all = fn (string ...$statuses) => $copies->every(fn (PlatformCampaign $copy) => in_array($copy->status, $statuses, true));
        $isShowing = $copies->contains(fn (PlatformCampaign $copy) => in_array($copy->status, ['active', 'review'], true));

        if ($campaign->status === 'active' && $this->byHand($campaign) === []) {
            $new = match (true) {
                $all('failed') => ['paused', $copies->first()->note],
                $all('ended') => ['completed', null],
                $all('paused', 'ended', 'failed') => ['paused', 'Paused in '.AdPlatforms::MANAGERS[$copies->firstWhere('status', 'paused')?->provider ?? $copies->first()->provider].'.'],
                default => null,
            };
            $new && $campaign->update(['status' => $new[0], 'paused_reason' => Str::limit((string) $new[1], 250) ?: null]);
        } elseif ($isShowing && in_array($campaign->status, ['paused', 'completed'], true)) {
            $campaign->update(['status' => 'active', 'paused_reason' => null, 'judged_from' => agency()->today()->addDay()]);
        }
    }

    /**
     * Channels that a person has to look after: no ad account is connected for
     * them, so TravelSetu can neither show the ad nor stop it.
     *
     * @return array<int, string>
     */
    public function byHand(Campaign $campaign): array
    {
        $steered = $campaign->loadMissing('platforms')->platforms->filter(fn (PlatformCampaign $copy) => $this->accountOf($copy) !== null)->pluck('provider')->all();

        return array_values(array_filter($campaign->channels, fn (string $channel) => ! in_array($channel, AdPlatforms::FREE, true) && ! in_array(AdPlatforms::CHANNELS[$channel] ?? null, $steered, true)));
    }

    /** @return array<int, array<string, mixed>> the campaign in each ad account, for its page */
    public function copies(Campaign $campaign): array
    {
        return $campaign->loadMissing('platforms')->platforms->map(function (PlatformCampaign $copy) {
            $account = $this->accountOf($copy);

            return [
                'id' => $copy->id, 'provider' => $copy->provider, 'name' => $copy->place(), 'status' => $copy->status, 'note' => $copy->note, 'remarks' => $copy->parts['remarks'] ?? [], 'is_practice' => $copy->is_practice,
                'budget_daily' => $copy->budget_daily, 'budget_total' => $copy->budget_total, 'seen_at' => $copy->seen_at, 'is_connected' => $account !== null, 'manager' => AdPlatforms::MANAGERS[$copy->provider],
                'link' => $account && $copy->external_id ? $this->platforms->driver($account)->link($copy) : null,
            ];
        })->all();
    }

    /** Everything that only happened in practice goes, so it never mixes with real money. */
    public function endPractice(string $provider): void
    {
        PlatformCampaign::query()->with('campaign')->where('provider', $provider)->where('is_practice', true)->get()->each(function (PlatformCampaign $copy) {
            // Its numbers go with it.
            $copy->delete();
            $campaign = $copy->campaign;
            if (! $campaign->platforms()->exists() && in_array($campaign->status, ['active', 'paused'], true)) {
                $campaign->update(['status' => 'draft', 'paused_reason' => null]);
            }
        });
        AdAudience::query()->where('provider', $provider)->where('is_practice', true)->delete();
    }

    /** @return array<int, string> one for each budget: Facebook and Instagram share an ad account */
    public static function accountsNeeded(array $channels): array
    {
        return array_values(array_unique(array_map(fn (string $channel) => AdPlatforms::CONNECTIONS[$channel] ?? $channel, array_diff($channels, AdPlatforms::FREE))));
    }

    /** @return Collection<string, Integration> */
    private function accountsFor(Campaign $campaign): Collection
    {
        return $this->platforms->accounts()->only(self::accountsNeeded($campaign->channels));
    }

    /** The connected account a copy lives in, or null after the agency moved to another one. */
    private function accountOf(PlatformCampaign $copy): ?Integration
    {
        $account = $this->platforms->connected()->get($copy->provider);

        return $account && AdPlatforms::idOf($account) === $copy->account_id ? $account : null;
    }

    /**
     * Who sees it, in the ids of this ad account. An ad for one group must not
     * run for everybody by mistake. Leaving somebody out, or looking for more
     * people like them, is only a wish.
     */
    private function choosePeople(Integration $account, PlatformCampaign $copy): void
    {
        $who = $copy->campaign->audience;
        $name = fn (string $group) => '"'.Audiences::GROUPS[$group]['name'].'"';

        $copy->part('show_to', function () use ($account, $copy, $who, $name) {
            $ids = [];
            foreach ($who['groups'] ?? [] as $group) {
                $ids[] = $this->audiences->idFor($account, $group) ?? throw new AdFailed($this->audiences->whyMissing($account, $group));
                if ($this->audiences->isTooSmall($account, $group)) {
                    $account->isSandbox() || throw new AdFailed("The group {$name($group)} is too small for an ad. An ad account needs at least 100 people it can find. Choose more groups, or show the ad to everyone in your places.");
                    $copy->remark("The group {$name($group)} is small. A real ad account needs at least 100 people it can find before it shows the ad.");
                }
            }
            foreach ($this->platforms->driver($account)->findsAlike() ? $who['alike'] ?? [] : [] as $group) {
                try {
                    $id = $this->audiences->alikeIdFor($account, $group);
                } catch (AdFailed $e) {
                    $id = $e->canRetry ? throw $e : null;
                }
                $id ? $ids[] = $id : $copy->remark("People like {$name($group)} could not be looked for, because the group is too small. The ad uses the places and interests you chose.");
            }

            return $ids;
        });
        $copy->part('hide_from', function () use ($account, $copy, $who, $name) {
            $ids = [];
            foreach ($who['without'] ?? [] as $group) {
                $id = $this->audiences->idFor($account, $group, evenEmpty: true);
                $id ? $ids[] = $id : $copy->remark("People in the group {$name($group)} also see the ad. {$this->audiences->whyMissing($account, $group)}");
            }

            return $ids;
        });
    }

    /** Do the same thing to every copy with one of these statuses. Those that only wait in the queue just change their status. */
    private function each(Campaign $campaign, array $statuses, string $status, Closure $work): void
    {
        $copies = $campaign->platforms()->whereIn('status', $statuses)->get()->filter(fn (PlatformCampaign $copy) => $this->accountOf($copy) !== null);
        $problems = $this->tryEach($copies, function (AdPlatform $driver, Integration $account, PlatformCampaign $copy) use ($work, $status) {
            if ($copy->external_id === null) {
                // Never made: switched on again, it goes back in the queue.
                $copy->update(['status' => $status === 'active' ? 'failed' : $status]);

                return;
            }
            $work($driver, $account, $copy);
            $copy->update(['status' => $status, 'note' => null]);
        });
        if ($problems !== []) {
            throw new UserFacing(implode(' ', $problems));
        }
    }

    /** @return array<int, string> what went wrong, in words */
    private function tryEach(Collection $copies, Closure $work): array
    {
        $problems = [];
        foreach ($copies as $copy) {
            $account = $this->accountOf($copy);
            if (! $account->isUsable()) {
                $problems[] = "{$account->definition()['name']} needs new keys, so TravelSetu can't reach this ad. Renew them in Settings, Marketing, or do it in ".AdPlatforms::MANAGERS[$copy->provider].'.';

                continue;
            }
            try {
                $work($this->platforms->driver($account), $account, $copy);
            } catch (AdFailed $e) {
                $problems[] = $e->getMessage();
            }
        }

        return array_values(array_unique($problems));
    }
}
