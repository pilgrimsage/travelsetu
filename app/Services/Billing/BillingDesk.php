<?php

namespace App\Services\Billing;

use App\Exceptions\UserFacing;
use App\Models\Agency;
use App\Models\ItineraryTemplate;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Notifications\Notices;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * What an agency pays TravelSetu. Every period is one invoice with one
 * checkout link. Paying it switches the plan on until the period ends.
 *
 * All methods work on the current agency.
 */
class BillingDesk
{
    /** The owner gets an email this many days before the free trial ends. */
    private const WARN_DAYS = 3;

    public function __construct(private readonly Notices $notices) {}

    /** Start a new plan, a renewal or a change of plan. Returns the page to pay on. */
    public function checkout(Plan $plan, string $cycle, User $by): SubscriptionInvoice
    {
        $cycle = $cycle === 'yearly' ? 'yearly' : 'monthly';
        if (agency()->suspended_by === 'platform') {
            throw new UserFacing('TravelSetu paused this agency. Write to us before you pay.');
        }
        if ($reason = $this->whyNot($plan)) {
            throw new UserFacing($reason);
        }

        $subscription = $this->subscription();
        $invoice = DB::transaction(function () use ($subscription, $plan, $cycle) {
            $subscription->invoices()->where('status', 'due')->update(['status' => 'void']);

            return $this->makeInvoice($subscription, $plan, $cycle);
        });
        $this->openCheckout($invoice, $by);

        return $invoice;
    }

    /** Safe to call twice: the gateway may tell us about one payment more than once. */
    public function markPaid(SubscriptionInvoice $invoice, string $gateway, ?string $paymentId = null): void
    {
        DB::transaction(function () use ($invoice, $gateway, $paymentId) {
            $invoice = SubscriptionInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status === 'paid') {
                return;
            }
            $agency = agency();
            // Who pays after the agency was closed gets the full time from that day on.
            if (! $agency->canWork() && $invoice->period_start->lt($agency->today())) {
                $invoice->fill($this->period($agency->today(), $invoice->cycle));
            }
            $invoice->fill(['status' => 'paid', 'paid_at' => now(), 'gateway' => $gateway, 'gateway_payment_id' => $paymentId])->save();

            $subscription = $invoice->subscription;
            $goesOn = $subscription->status === 'active' && $this->isRenewal($subscription, $invoice->plan_id, $invoice->cycle) && $subscription->current_period_end?->isFuture();
            $subscription->update([
                'plan_id' => $invoice->plan_id, 'cycle' => $invoice->cycle, 'amount' => $invoice->price(), 'status' => 'active', 'gateway' => $gateway, 'cancel_at_period_end' => false,
                'current_period_start' => $goesOn ? $subscription->current_period_start : $agency->localTime($invoice->period_start->toDateString()),
                'current_period_end' => $agency->localTime($invoice->period_end->toDateString()),
            ]);
            // Money does not open an agency that TravelSetu itself has paused.
            $agency->update(['plan_id' => $invoice->plan_id] + ($agency->suspended_by === 'platform' ? [] : ['status' => 'active', 'suspended_at' => null, 'suspended_by' => null, 'suspended_reason' => null]));
            $agency->setRelation('plan', $invoice->plan);
        });
    }

    /** What the paid days that are left are worth, before tax. It comes off the first bill of another plan. */
    public function unused(): float
    {
        $subscription = $this->subscription();
        $paid = $subscription->invoices()->where('status', 'paid')->latest('paid_at')->latest('id')->first();
        if ($paid === null || agency()->status !== 'active') {
            return 0.0;
        }
        $days = (int) $paid->period_start->diffInDays($paid->period_end);
        $left = (int) max(agency()->today(), $this->day($subscription->current_period_start))->diffInDays($this->day($subscription->current_period_end));

        return Money::round($paid->price() * max(0, $left) / $days);
    }

    public function cancelAtPeriodEnd(bool $cancel): void
    {
        $subscription = $this->subscription();
        if ($subscription->status !== 'active' && $cancel) {
            throw new UserFacing('There is no paid plan to cancel.');
        }
        $subscription->update(['cancel_at_period_end' => $cancel]);
        $cancel && $subscription->invoices()->where('status', 'due')->update(['status' => 'void']);
    }

    /** Why this agency can't move to a plan yet, or null when it can. */
    public function whyNot(Plan $plan): ?string
    {
        if (config('travelsetu.billing.driver') === 'skip') {
            return 'Plan checkout is switched off. Contact the platform administrator.';
        }

        foreach ($this->usage() as $key => $row) {
            $limit = $plan->limit($key);
            if ($key !== 'ai_replies' && $limit !== null && $row['used'] > $limit) {
                return "{$plan->name} allows {$limit} ".mb_strtolower($row['label'])." and you have {$row['used']}. Remove some first.";
            }
        }

        return null;
    }

    /** @return array<string, array{label: string, used: int, limit: ?int}> */
    public function usage(): array
    {
        $month = agency()->now()->startOfMonth()->utc();

        return [
            'team_members' => ['label' => 'Team members', 'used' => User::query()->where('is_active', true)->count(), 'limit' => agency()->limit('team_members')],
            'itinerary_templates' => ['label' => 'Itinerary templates of your own', 'used' => ItineraryTemplate::query()->where('is_ready_made', false)->count(), 'limit' => agency()->limit('itinerary_templates')],
            'ai_replies' => ['label' => 'AI replies this month', 'used' => (int) DB::table('ai_usages')->where('agency_id', agency()->id)->where('service', 'chat')->where('created_at', '>=', $month)->count(), 'limit' => agency()->limit('ai_replies')],
        ];
    }

    /**
     * Renew, remind and suspend. Runs once a day for each agency.
     */
    public function runDaily(): void
    {
        $agency = agency();
        $subscription = $this->subscription();
        $grace = (int) config('travelsetu.grace_days');

        if ($agency->status === 'trial') {
            $ends = $agency->trial_ends_at;
            if ($ends?->isPast()) {
                $this->suspend($agency, $subscription, 'Your free trial has ended. Choose a plan to continue. Your data is safe.');
            } elseif ($ends !== null && (int) $agency->today()->diffInDays($this->day($ends)) === self::WARN_DAYS) {
                $this->tellOwner("Your free trial ends on {$this->day($ends)->format('j M Y')}", 'Choose a plan before that day and your team works on without a break. If you pay early, you keep the free days that are left.');
            }

            return;
        }
        if (! in_array($agency->status, ['active', 'past_due'], true) || $subscription->current_period_end === null) {
            return;
        }

        $end = $subscription->current_period_end;
        if ($subscription->cancel_at_period_end) {
            if ($end->isPast()) {
                $subscription->update(['status' => 'cancelled']);
                $agency->update(['status' => 'cancelled', 'suspended_reason' => 'Your plan has ended. Choose a plan to start again. Your data is safe.']);
                $this->tellOwner('Your TravelSetu plan has ended', 'You cancelled it, so there is nothing to pay. Your data is safe. You can sign in to download it, or to choose a plan and start again.');
            }

            return;
        }

        // The renewal invoice is ready 5 days early, so there is time to pay.
        if (config('travelsetu.billing.driver') !== 'skip' && $end->subDays(5)->isPast() && $subscription->invoices()->where('status', 'due')->doesntExist()) {
            $invoice = $this->makeInvoice($subscription, $subscription->plan, $subscription->cycle);
            $agency->owner && $this->openCheckout($invoice, $agency->owner);
        }
        if ($end->isPast() && $agency->status === 'active') {
            $subscription->update(['status' => 'past_due']);
            $agency->update(['status' => 'past_due']);
            $this->tellOwner('Your TravelSetu bill is open', "Your {$subscription->plan->name} plan was paid until {$this->day($end)->subDay()->format('j M Y')}. Please pay the next bill before {$this->day($end)->addDays($grace)->format('j M Y')}, so your team can go on working.");
        }
        if ($end->addDays($grace)->isPast()) {
            $this->suspend($agency, $subscription, 'Your plan was not renewed. Pay the open invoice to continue. Your data is safe.');
        }
    }

    public function subscription(): Subscription
    {
        return Subscription::query()->with('plan')->latest('id')->first()
            ?? Subscription::query()->create(['plan_id' => agency()->plan_id, 'amount' => agency()->plan->price_monthly]);
    }

    private function suspend(Agency $agency, Subscription $subscription, string $reason): void
    {
        $subscription->update(['status' => 'past_due']);
        $agency->update(['status' => 'suspended', 'suspended_at' => now(), 'suspended_by' => 'billing', 'suspended_reason' => $reason]);
        $this->tellOwner("TravelSetu is closed for {$agency->name}", "{$reason} You can still sign in to pay, or to download everything.");
    }

    /** A banner in the app says the same, but an owner who stays away never sees it. */
    private function tellOwner(string $title, string $text): void
    {
        $this->notices->owner($title, $text, route('billing.show'), 'Open plan and billing');
    }

    private function makeInvoice(Subscription $subscription, Plan $plan, string $cycle): SubscriptionInvoice
    {
        $isRenewal = $this->isRenewal($subscription, $plan->id, $cycle);
        $price = $plan->price($cycle);
        $credit = $isRenewal ? 0.0 : $this->unused();
        if ($credit >= $price) {
            throw new UserFacing($this->tooEarly($subscription, $plan, $cycle, $credit));
        }
        $amount = Money::subtract($price, $credit);
        $percent = (float) config('travelsetu.billing.tax_percent');
        $start = $this->startOf($subscription, $isRenewal);

        return $subscription->invoices()->create([
            'plan_id' => $plan->id, 'number' => 'TSB-'.now()->format('ym').'-'.strtoupper(Str::random(6)), 'cycle' => $cycle,
            'amount' => $amount, 'credit' => $credit, 'tax_percent' => $percent, 'tax' => Money::percent($amount, $percent), 'due_on' => $start,
        ] + $this->period($start, $cycle));
    }

    private function isRenewal(Subscription $subscription, int $planId, string $cycle): bool
    {
        return in_array(agency()->status, ['active', 'past_due'], true) && $subscription->plan_id === $planId && $subscription->cycle === $cycle;
    }

    /** The first day a new bill pays for. */
    private function startOf(Subscription $subscription, bool $isRenewal): CarbonImmutable
    {
        $today = agency()->today();
        $end = $this->day($subscription->current_period_end);

        return match (agency()->status) {
            // Nobody loses free days by paying early.
            'trial' => max($today, $end),
            // A renewal goes on where the last period ends. Another plan starts now.
            'active' => $isRenewal ? $end : max($today, $this->day($subscription->current_period_start)),
            // They kept working while the bill was open, so those days count.
            'past_due' => $end,
            default => $today,
        };
    }

    /** @return array{period_start: CarbonImmutable, period_end: CarbonImmutable} */
    private function period(CarbonImmutable $start, string $cycle): array
    {
        return ['period_start' => $start, 'period_end' => $cycle === 'yearly' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow()];
    }

    /** The date of a stored moment, where the agency is. */
    private function day(?CarbonImmutable $at): CarbonImmutable
    {
        return $at === null ? agency()->today() : CarbonImmutable::parse($at->setTimezone(agency()->timezone)->toDateString());
    }

    private function tooEarly(Subscription $subscription, Plan $plan, string $cycle, float $credit): string
    {
        $end = $this->day($subscription->current_period_end);
        $left = max(agency()->today(), $this->day($subscription->current_period_start))->diffInDays($end);
        $from = $end->subDays((int) ceil($plan->price($cycle) / ($credit / $left)) - 1);

        return "Your {$subscription->plan->name} plan is paid until {$end->subDay()->format('j M Y')}. What is left of it is worth more than ".($cycle === 'yearly' ? 'a year' : 'a month')." of {$plan->name}, so you can change from {$from->format('j M Y')} on.";
    }

    private function openCheckout(SubscriptionInvoice $invoice, User $by): void
    {
        if (config('travelsetu.billing.driver') === 'sandbox') {
            $invoice->update(['gateway' => 'sandbox', 'checkout_url' => route('billing.sandbox', $invoice->id)]);

            return;
        }

        if (config('travelsetu.billing.driver') !== 'razorpay') {
            throw new UserFacing('Plan checkout is switched off.');
        }

        $keys = config('travelsetu.billing.razorpay');
        try {
            $response = Http::baseUrl('https://api.razorpay.com/v1/')->withBasicAuth((string) $keys['key'], (string) $keys['secret'])->acceptJson()->asJson()->timeout(20)->post('payment_links', [
                'amount' => Money::toMinor($invoice->total()), 'currency' => $invoice->plan->currency, 'reference_id' => $invoice->number, 'description' => "TravelSetu {$invoice->plan->name}, {$invoice->cycle}",
                'customer' => array_filter(['name' => $by->name, 'email' => $by->email]), 'notify' => ['sms' => false, 'email' => true], 'reminder_enable' => true,
                'notes' => ['agency_id' => (string) agency()->id, 'subscription_invoice_id' => (string) $invoice->id], 'callback_url' => route('billing.show'), 'callback_method' => 'get',
            ]);
        } catch (ConnectionException) {
            throw new UserFacing('The payment page could not be opened. Try again in a minute.');
        }
        if ($response->failed()) {
            report(new \RuntimeException('Billing link failed: '.$response->status().' '.$response->json('error.description')));
            throw new UserFacing('The payment page could not be opened. Try again in a minute.');
        }
        $invoice->update(['gateway' => 'razorpay', 'gateway_link_id' => $response->json('id'), 'checkout_url' => $response->json('short_url')]);
    }
}
