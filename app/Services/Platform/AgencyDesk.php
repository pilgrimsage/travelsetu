<?php

namespace App\Services\Platform;

use App\Exceptions\UserFacing;
use App\Models\Agency;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Activity;
use App\Services\Billing\BillingDesk;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * What platform admins can change for an agency. Every change is written in the
 * agency's own activity list, so its owner can see that we did something.
 */
class AgencyDesk
{
    private const OPEN = ['suspended_at' => null, 'suspended_by' => null, 'suspended_reason' => null];

    public function __construct(private readonly TenantContext $context, private readonly BillingDesk $billing) {}

    /** The new price counts from the next bill. An open bill for the old plan is withdrawn. */
    public function movePlan(Agency $agency, Plan $plan, User $by): void
    {
        $this->for($agency, function (Agency $agency) use ($plan) {
            if ($agency->plan_id === $plan->id) {
                return null;
            }
            $agency->update(['plan_id' => $plan->id]);
            $subscription = $this->billing->subscription();
            $subscription->invoices()->where('status', 'due')->update(['status' => 'void']);
            $subscription->update(['plan_id' => $plan->id, 'amount' => $plan->price($subscription->cycle)]);

            return "moved the agency to the {$plan->name} plan";
        }, $by);
    }

    /** Also brings back an agency whose trial has ended. */
    public function extendTrial(Agency $agency, string $day, User $by): void
    {
        $this->for($agency, function (Agency $agency) use ($day) {
            $subscription = $this->billing->subscription();
            if (in_array($agency->status, ['active', 'past_due'], true)) {
                throw new UserFacing('This agency already pays for a plan, so there is no trial to extend.');
            }
            $end = $agency->localTime("{$day} 23:59:59");
            $agency->update(['status' => 'trial', 'trial_ends_at' => $end] + self::OPEN);
            $subscription->update(['status' => 'trialing', 'current_period_end' => $end, 'cancel_at_period_end' => false]);

            return 'extended the free trial to '.$agency->localTime($day)->setTimezone($agency->timezone)->format('j M Y');
        }, $by);
    }

    public function suspend(Agency $agency, string $reason, User $by): void
    {
        $this->for($agency, function (Agency $agency) use ($reason) {
            $agency->update(['status' => 'suspended', 'suspended_at' => now(), 'suspended_by' => 'platform', 'suspended_reason' => $reason]);

            return "paused the agency: {$reason}";
        }, $by);
    }

    /** Back to what the agency paid for: its trial, its plan, or a few days to pay. */
    public function activate(Agency $agency, User $by): void
    {
        $this->for($agency, function (Agency $agency) {
            if ($agency->canWork()) {
                return null;
            }
            $subscription = $this->billing->subscription();
            $status = match (true) {
                $subscription->status !== 'trialing' && (bool) $subscription->current_period_end?->isFuture() => 'active',
                (bool) $agency->trial_ends_at?->isFuture() => 'trial',
                default => throw new UserFacing('The trial and the paid period are over. Give the agency more trial days instead.'),
            };
            $agency->update(['status' => $status] + self::OPEN);
            $subscription->update(['status' => $status === 'trial' ? 'trialing' : 'active']);

            return 'opened the agency again';
        }, $by);
    }

    /** @param  \Closure(Agency): ?string  $work  Returns what was done, for the activity list. */
    private function for(Agency $agency, \Closure $work, User $by): void
    {
        $this->context->run($agency, fn () => DB::transaction(function () use ($agency, $work, $by) {
            Subscription::query()->lockForUpdate()->first();
            if ($done = $work($agency)) {
                Activity::log('platform.change', "TravelSetu support {$done}.", properties: ['admin' => $by->name]);
            }
        }));
    }
}
