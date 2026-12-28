<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\SubscriptionInvoice;

/**
 * The plans on sale, next to what the agency has and uses now. Shown on the
 * billing page and in Settings.
 */
class PlanCatalogue
{
    public function desk(BillingDesk $billing): array
    {
        $subscription = $billing->subscription();
        $agency = agency();

        return [
            'plans' => $this->plans()->map(fn (Plan $plan) => $this->card($plan) + ['current' => $plan->id === $agency->plan_id, 'why_not' => $billing->whyNot($plan)])->values(),
            'subscription' => [
                'status' => $agency->status, 'cycle' => $subscription->cycle, 'amount' => $subscription->amount, 'ends_at' => $agency->status === 'trial' ? $agency->trial_ends_at : $subscription->current_period_end,
                'cancels' => $subscription->cancel_at_period_end, 'reason' => $agency->suspended_reason, 'unused' => $billing->unused(), 'locked' => $agency->suspended_by === 'platform',
            ],
            'tax_percent' => (float) config('travelsetu.billing.tax_percent'),
            'usage' => $billing->usage(),
            'open_invoice' => ($due = SubscriptionInvoice::query()->with('plan')->where('status', 'due')->latest('id')->first()) ? $this->invoice($due) : null,
        ];
    }

    public function plans()
    {
        return Plan::query()->where(fn ($q) => $q->where('is_public', true)->orWhere('id', agency()->plan_id))->orderBy('sort')->get();
    }

    public function card(Plan $plan): array
    {
        return ['id' => $plan->id, 'code' => $plan->code, 'name' => $plan->name, 'tagline' => $plan->tagline, 'monthly' => $plan->price('monthly'), 'yearly' => $plan->price('yearly'), 'currency' => $plan->currency, 'highlights' => $plan->highlights, 'limits' => $plan->limits];
    }

    public function invoice(SubscriptionInvoice $invoice): array
    {
        return [
            'id' => $invoice->id, 'number' => $invoice->number, 'plan' => $invoice->plan->name, 'cycle' => $invoice->cycle, 'amount' => $invoice->total(), 'credit' => $invoice->credit, 'tax' => $invoice->tax, 'url' => $invoice->gateway === config('travelsetu.billing.driver') ? $invoice->checkout_url : null, 'currency' => $invoice->plan->currency, 'status' => $invoice->status,
            'from' => $invoice->period_start->toDateString(), 'to' => $invoice->period_end->subDay()->toDateString(), 'due_on' => $invoice->due_on?->toDateString(), 'paid_at' => $invoice->paid_at,
        ];
    }
}
