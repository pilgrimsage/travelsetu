<?php

namespace App\Services\Marketing;

use App\Exceptions\UserFacing;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\User;
use App\Services\Activity;
use App\Services\Ads\AdDesk;
use App\Services\Ads\AdPlatforms;
use App\Services\Automation\Automations;
use App\Services\Automation\OwnRules;
use App\Services\Notifications\Notices;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * The rules about ads: the ones in Settings, Automations, and those an agency
 * made itself. They run after every look at the ad accounts, so they judge
 * fresh numbers, and they change an ad in its ad account first. When that is
 * refused the ad still costs money, so the owner hears about it.
 */
class AdRules
{
    /** How long a budget for the whole campaign has to last when it has no end date. */
    private const DAYS_WITHOUT_END = 30;

    public function __construct(
        private readonly Automations $automations,
        private readonly CampaignNumbers $numbers,
        private readonly AdDesk $desk,
        private readonly Notices $notices,
    ) {}

    public function run(): void
    {
        if (! agency()->allows('ads.automation')) {
            return;
        }
        $rules = [$this->pauseCostly(...), $this->pauseNoBooking(...), $this->raiseWinner(...)];
        foreach (OwnRules::active('campaign') as $own) {
            $rules[] = fn (Campaign $campaign) => $this->follow($own, $campaign);
        }

        foreach (Campaign::query()->with('platforms')->where('status', 'active')->orderBy('id')->get() as $campaign) {
            foreach ($rules as $rule) {
                // The rule before this one may have paused it. A rule that breaks must not stop the others.
                $campaign->status === 'active' && rescue(fn () => $rule($campaign));
            }
        }
    }

    /** A lead that costs more than this is too dear. The agency sets the number in the first rule. */
    public function dearLead(): float
    {
        return (float) $this->automations->config('pause_costly', 'cost_per_lead', 800);
    }

    /** @return Collection<int, Automation> the rules that come with TravelSetu */
    public function switches(): Collection
    {
        return Automation::query()->where('area', 'marketing')->where('is_own', false)->orderBy('sort')->get();
    }

    private function pauseCostly(Campaign $campaign): void
    {
        [$days, $enough, $limit] = [(int) $this->automations->config('pause_costly', 'days', 7), (int) $this->automations->config('pause_costly', 'min_leads', 3), $this->dearLead()];
        $sum = $this->numbers->lately($campaign, $days);
        $why = match (true) {
            $sum === null => null,
            $sum['leads'] >= $enough => $sum['cost_per_lead'] > $limit ? "A lead cost {$this->money($sum['cost_per_lead'])} in the last {$days} days, and your limit is {$this->money($limit)}." : null,
            // Too few leads to work out a price, but the money for them is gone.
            $sum['spend'] >= $limit * $enough => "It spent {$this->money($sum['spend'])} in the last {$days} days and brought ".($sum['leads'] ? $sum['leads'].' '.Str::plural('lead', $sum['leads']) : 'no leads').'.',
            default => null,
        };
        $why && $this->act('pause_costly', $campaign, fn () => $this->pause($campaign, $why));
    }

    private function pauseNoBooking(Campaign $campaign): void
    {
        $sum = $this->numbers->lately($campaign);
        if ($sum !== null && $sum['bookings'] === 0 && $sum['spend'] >= (float) $this->automations->config('pause_no_booking', 'spend', 10000)) {
            $this->act('pause_no_booking', $campaign, fn () => $this->pause($campaign, "It spent {$this->money($sum['spend'])} and nobody booked.", $this->newAudience($campaign)));
        }
    }

    private function raiseWinner(Campaign $campaign): void
    {
        $days = (int) $this->automations->config('raise_winner', 'days', 14);
        $sum = $this->numbers->lately($campaign, $days);
        if ($sum !== null && $sum['bookings'] >= (int) $this->automations->config('raise_winner', 'bookings', 5) && ! $this->hasActed('raise_winner', $campaign, $days)) {
            $this->act('raise_winner', $campaign, fn () => $this->budget(
                $campaign, (float) $this->automations->config('raise_winner', 'percent', 20), (float) $this->automations->config('raise_winner', 'max_daily', 3000), "It booked {$sum['bookings']} times in the last {$days} days.",
            ));
        }
    }

    /** One of the agency's own rules. All of its conditions have to fit. */
    private function follow(Automation $rule, Campaign $campaign): void
    {
        foreach ($rule->config['if'] as $condition) {
            $sum = $this->numbers->lately($campaign, (int) $condition['days']);
            if ($sum === null || ! $this->fits($condition, $sum)) {
                return;
            }
        }
        $does = array_column($rule->config['then'], 'do');
        // After a pause somebody has to switch it on again, and then it is judged afresh. The rest would come back every day.
        if (! in_array('pause', $does, true) && $this->hasActed($rule->key, $campaign, (int) max(array_column($rule->config['if'], 'days')))) {
            return;
        }

        $this->act($rule->key, $campaign, function () use ($rule, $campaign, $sum) {
            $why = "It spent {$this->money($sum['spend'])} and brought {$sum['leads']} ".Str::plural('lead', $sum['leads'])." and {$sum['bookings']} ".Str::plural('booking', $sum['bookings']).'.';
            $said = false;
            foreach ($rule->config['then'] as $step) {
                $said = match ($step['do']) {
                    'pause' => $this->pause($campaign, $why),
                    // Nothing to do when the budget is as high as the rule allows.
                    'raise' => $this->budget($campaign, (float) $step['percent'], (float) $step['amount'], $why) ?: $said,
                    'lower' => $this->budget($campaign, -(float) $step['percent'], null, $why) ?: $said,
                    // Always the last step, so the person reads what was done.
                    'tell' => $this->tell((int) $step['person'], $campaign, $said ?: ["Your rule fits {$campaign->name}", $why], OwnRules::words($rule, 'when')),
                };
            }

            return $said;
        }, tellsOwner: false);
    }

    private function fits(array $condition, array $sum): bool
    {
        return match ($condition['is']) {
            'lead_cost' => $sum['cost_per_lead'] !== null && $sum['cost_per_lead'] > (float) $condition['amount'],
            'booking_cost' => $sum['cost_per_booking'] !== null && $sum['cost_per_booking'] > (float) $condition['amount'],
            'no_leads' => $sum['leads'] === 0 && $sum['spend'] >= (float) $condition['amount'],
            'no_bookings' => $sum['bookings'] === 0 && $sum['spend'] >= (float) $condition['amount'],
            'leads' => $sum['leads'] >= (int) $condition['count'],
            'bookings' => $sum['bookings'] >= (int) $condition['count'],
            default => false,
        };
    }

    /**
     * Do the work of a rule once a day, and tell people.
     *
     * @param  Closure(): (array{string, string}|false)  $work  Gives a title and what happened, or false when there was nothing to do
     */
    private function act(string $key, Campaign $campaign, Closure $work, bool $tellsOwner = true): void
    {
        $day = "campaign:{$campaign->id}:".agency()->today()->toDateString();
        try {
            $this->automations->once($key, $day, function () use ($campaign, $work, $tellsOwner) {
                $said = $work();
                if ($said === false) {
                    return false;
                }
                Activity::log('campaign.rule', implode('. ', $said), $campaign);
                $tellsOwner && $this->notices->owner($said[0], $said[1], route('marketing.show', $campaign), 'Open the campaign');

                return implode('. ', $said);
            }, $campaign);
        } catch (UserFacing $e) {
            // The next look tries again. People hear it once a day.
            $title = "A rule could not change {$campaign->name}";
            if ($this->automations->failed($key, "{$day}:failed", $e->getMessage(), $campaign)) {
                Activity::log('campaign.rule_failed', "{$title}. {$e->getMessage()}", $campaign);
                $this->notices->owner($title, "The ad still runs. {$e->getMessage()}", route('marketing.show', $campaign), 'Open the campaign');
            }
        }
    }

    /** @return array{string, string} */
    private function pause(Campaign $campaign, string $why, string $tip = ''): array
    {
        $this->desk->pause($campaign, $why);

        return ["{$campaign->name} was paused", $this->join($why, $tip, $this->byHand($campaign, 'pause it'))];
    }

    /** @return array{string, string}|false */
    private function budget(Campaign $campaign, float $percent, ?float $mostADay, string $why): array|false
    {
        $isTotal = $campaign->budget_total !== null;
        $old = $isTotal ? $campaign->budget_total : $campaign->budget_daily;
        if ($old === null) {
            return ["Look at the budget of {$campaign->name}", $this->join($why, 'Its budget is set for each of its ad groups, so TravelSetu can\'t change it.')];
        }
        $days = $isTotal ? (int) ($campaign->starts_on && $campaign->ends_on ? $campaign->starts_on->diffInDays($campaign->ends_on) + 1 : self::DAYS_WITHOUT_END) : 1;
        $new = $old * (1 + $percent / 100);
        $new = $mostADay === null ? $new : min($new, $mostADay * $days);
        // Nobody sets a budget of 1,234.56.
        $new = round($new, $new >= 100 ? 0 : 2);
        if ($percent > 0 ? $new <= $old : $new >= $old) {
            return false;
        }
        $this->desk->change($campaign, $new, $campaign->ends_on?->toDateString());

        return ["The budget of {$campaign->name} went ".($percent > 0 ? 'up' : 'down'), $this->join($why, "Its budget was {$this->money($old)} and is now {$this->money($new)} ".($isTotal ? 'in all' : 'a day').'.', $this->byHand($campaign, 'change it'))];
    }

    /** @param array{string, string} $said @return array{string, string} */
    private function tell(int $person, Campaign $campaign, array $said, string $when): array
    {
        $to = User::query()->where('is_active', true)->find($person);
        $to && $this->notices->ask($to, $said[0], $this->join($said[1], "Your rule: {$when}."), $campaign);

        return [$said[0], $this->join($said[1], $to ? "{$to->name} was told." : 'Nobody was told, because the person in the rule has left.')];
    }

    /** Where the people live who did book, and who this ad was never shown to. */
    private function newAudience(Campaign $campaign): string
    {
        $shown = array_map(mb_strtolower(...), $campaign->audience['locations'] ?? []);
        $cities = Customer::query()->whereNotNull('city')->whereHas('trips', fn ($q) => $q->booked())->groupBy('city')->orderByRaw('count(*) desc, city')->limit(20)->pluck('city')
            ->reject(fn (string $city) => in_array(mb_strtolower($city), $shown, true))->take(3);

        return $cities->isEmpty()
            ? 'Try it with people like the ones who gave you five stars, or with other interests.'
            : "Most of your other bookings come from {$cities->join(', ', ' and ')}. Try it there.";
    }

    /** What is left for a person, because no ad account is connected for these channels. */
    private function byHand(Campaign $campaign, string $what): string
    {
        $places = array_map(fn (string $channel) => AdPlatforms::NAMES[$channel] ?? $channel, $this->desk->byHand($campaign));

        return $places === [] ? '' : 'No ad account is connected for '.Arr::join($places, ', ', ' and ').", so {$what} there yourself.";
    }

    /** Otherwise one good week would raise the budget every day. */
    private function hasActed(string $key, Campaign $campaign, int $days): bool
    {
        return AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', $key))->whereMorphedTo('subject', $campaign)->where('outcome', 'done')->where('created_at', '>', now()->subDays($days))->exists();
    }

    private function money(float $amount): string
    {
        return agency()->money(round($amount));
    }

    private function join(string ...$sentences): string
    {
        return implode(' ', array_filter($sentences));
    }
}
