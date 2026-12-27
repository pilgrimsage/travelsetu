<?php

namespace App\Services\Platform;

use App\Models\Agency;
use App\Models\SubscriptionInvoice;
use App\Support\Sql;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the people who run TravelSetu. Works across agencies, so it
 * runs in system mode and only ever returns counts, never traveller data.
 */
class PlatformNumbers
{
    public function __construct(private readonly TenantContext $context) {}

    public function overview(): array
    {
        return $this->context->system(function () {
            $byStatus = Agency::query()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');
            $monthly = (float) DB::table('subscriptions as s')->join('agencies as a', 'a.id', '=', 's.agency_id')->whereNull('a.deleted_at')->whereIn('a.status', ['active', 'past_due'])
                ->where('s.status', '<>', 'trialing')->whereRaw('s.id = (select max(id) from subscriptions where agency_id = a.id)')
                ->selectRaw("coalesce(sum(case when s.cycle = 'yearly' then s.amount / 12 else s.amount end), 0) as total")->value('total');

            return [
                'agencies' => (int) $byStatus->sum(), 'by_status' => $byStatus, 'monthly_revenue' => round($monthly, 2), 'yearly_revenue' => round($monthly * 12, 2),
                'paid_this_month' => (float) SubscriptionInvoice::query()->where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
                'trials_ending' => Agency::query()->where('status', 'trial')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count(),
                'new_this_month' => Agency::query()->where('created_at', '>=', now()->startOfMonth())->count(),
                'signups' => $this->signups(), 'by_plan' => $this->byPlan(),
            ];
        });
    }

    public function agencies(?string $search, ?string $status): LengthAwarePaginator
    {
        return $this->context->system(fn () => Agency::query()->with(['plan', 'owner'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%{$search}%")->orWhereLike('slug', "%{$search}%")->orWhereHas('owner', fn ($q) => $q->whereLike('email', "%{$search}%"))))
            ->withCount(['users' => fn ($q) => $q->where('is_active', true)])->addSelect($this->activity())
            ->latest('id')->paginate(20)->withQueryString()
            ->through(fn (Agency $agency) => $this->row($agency)));
    }

    public function agency(Agency $agency): array
    {
        return $this->context->system(function () use ($agency) {
            $full = Agency::query()->with(['plan', 'owner'])->withCount(['users' => fn ($q) => $q->where('is_active', true)])->addSelect($this->activity())->findOrFail($agency->id);

            return $this->row($full) + [
                'suspended_reason' => $full->suspended_reason,
                'subscription' => DB::table('subscriptions')->where('agency_id', $full->id)->latest('id')->first(['status', 'cycle', 'amount', 'current_period_end', 'cancel_at_period_end']),
                'invoices' => SubscriptionInvoice::query()->with('plan:id,name')->where('agency_id', $full->id)->latest('id')->limit(12)->get()->map(fn (SubscriptionInvoice $i) => ['id' => $i->id, 'number' => $i->number, 'plan' => $i->plan->name, 'cycle' => $i->cycle, 'amount' => $i->total(), 'status' => $i->status, 'due_on' => $i->due_on->toDateString(), 'paid_at' => $i->paid_at]),
                'connections' => DB::table('integrations')->where('agency_id', $full->id)->whereIn('status', ['connected', 'sandbox', 'error'])->get(['provider', 'status'])->map(fn ($row) => ['provider' => $row->provider, 'name' => config("travelsetu.integrations.{$row->provider}.name", $row->provider), 'status' => $row->status]),
                'ai_cost' => (float) DB::table('ai_usages')->where('agency_id', $full->id)->where('created_at', '>=', now()->subDays(30))->sum('cost'),
            ];
        });
    }

    /** @return array<string, Builder> */
    private function activity(): array
    {
        $since = now()->subDays(30);

        return [
            'leads_30' => DB::table('leads')->selectRaw('count(*)')->whereColumn('leads.agency_id', 'agencies.id')->where('leads.created_at', '>=', $since),
            'messages_30' => DB::table('messages')->selectRaw('count(*)')->whereColumn('messages.agency_id', 'agencies.id')->where('messages.created_at', '>=', $since),
            'trips_total' => DB::table('trips')->selectRaw('count(*)')->whereColumn('trips.agency_id', 'agencies.id'),
            'seen_at' => DB::table('users')->selectRaw('max(last_seen_at)')->whereColumn('users.agency_id', 'agencies.id'),
        ];
    }

    private function row(Agency $agency): array
    {
        return [
            'id' => $agency->id, 'name' => $agency->name, 'slug' => $agency->slug, 'status' => $agency->status, 'plan' => $agency->plan->name, 'plan_id' => $agency->plan_id, 'owner' => $agency->owner?->only('name', 'email'),
            'city' => $agency->city, 'users' => (int) $agency->users_count, 'leads' => (int) $agency->leads_30, 'messages' => (int) $agency->messages_30, 'trips' => (int) $agency->trips_total,
            'seen_at' => $agency->seen_at, 'trial_ends_at' => $agency->trial_ends_at, 'created_at' => $agency->created_at,
        ];
    }

    private function signups(): array
    {
        $rows = Agency::query()->withTrashed()->where('created_at', '>=', now()->startOfMonth()->subMonths(5))->toBase()->selectRaw(Sql::choose("date_format(created_at, '%Y-%m')", "to_char(created_at, 'YYYY-MM')").' as month, count(*) as n')->groupByRaw('1')->pluck('n', 'month');

        return array_map(function (int $i) use ($rows) {
            $month = now()->startOfMonth()->subMonths(5 - $i);

            return ['label' => $month->format('M'), 'count' => (int) ($rows[$month->format('Y-m')] ?? 0)];
        }, range(0, 5));
    }

    private function byPlan(): array
    {
        return DB::table('plans')->leftJoin('agencies', fn ($join) => $join->on('agencies.plan_id', '=', 'plans.id')->whereNull('agencies.deleted_at'))->groupBy('plans.id', 'plans.name', 'plans.sort')->orderBy('plans.sort')
            ->selectRaw("plans.name, count(agencies.id) as total, count(case when agencies.status = 'active' then agencies.id end) as paying")->get()->map(fn ($row) => ['name' => $row->name, 'total' => (int) $row->total, 'paying' => (int) $row->paying])->all();
    }
}
