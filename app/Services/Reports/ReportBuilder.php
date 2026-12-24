<?php

namespace App\Services\Reports;

use App\Enums\Channel;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures on the Reports page. Changes are against the same number of days
 * just before. With nothing to compare to, the change is null, never 100%.
 */
class ReportBuilder
{
    /** Numbers a saved report can show on top. */
    public const METRICS = [
        'leads' => 'Leads', 'sales' => 'Bookings', 'revenue' => 'Revenue', 'conversion' => 'Conversion',
        'average' => 'Average booking', 'due' => 'Payments due', 'hot' => 'Hot leads', 'overdue' => 'Overdue follow-ups',
    ];

    public function __construct(private readonly LeadPool $pool) {}

    /** @return array<string, array{value: float|int|null, change: ?int}> */
    public function metrics(DateRange $range, array $filters): array
    {
        $now = $this->measure($range, $filters);
        $before = ($previous = $range->previous()) ? $this->measure($previous, $filters) : null;

        return collect($now)->map(fn ($value, $key) => [
            'value' => $value,
            // What is owed and what is overdue are true today, not for a period.
            'change' => $before && ! in_array($key, ['due', 'overdue'], true) && $before[$key] ? (int) round(($value - $before[$key]) / $before[$key] * 100) : null,
        ])->all();
    }

    public function funnel(DateRange $range, array $filters): array
    {
        return array_map(fn (string $key, string $label) => [
            'key' => $key, 'label' => $label, 'count' => $this->pool->inStage($this->pool->query($range, $filters), $key)->count(),
        ], array_keys(LeadPool::FUNNEL), LeadPool::FUNNEL);
    }

    public function priorities(DateRange $range, array $filters): array
    {
        $counts = $this->pool->byPriority($this->pool->query($range, $filters));
        $total = array_sum($counts);

        return array_map(fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'count' => $counts[$key], 'percent' => $total ? (int) round($counts[$key] / $total * 100) : 0], array_keys(LeadPool::PRIORITIES), LeadPool::PRIORITIES);
    }

    public function risks(DateRange $range, array $filters): array
    {
        return array_map(fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'count' => $this->pool->atRisk($this->pool->query($range, $filters), $key)->count()], array_keys(LeadPool::RISKS), LeadPool::RISKS);
    }

    public function lostReasons(DateRange $range, array $filters): array
    {
        $rows = $this->pool->query($range, ['stage' => 'lost'] + $filters)->toBase()->selectRaw("coalesce(lost_reason, 'Not recorded') as reason, count(*) as total")->groupByRaw('1')->orderByDesc('total')->limit(6)->get();
        $total = $rows->sum('total');

        return $rows->map(fn ($row) => ['reason' => $row->reason, 'count' => (int) $row->total, 'percent' => (int) round($row->total / $total * 100)])->all();
    }

    public function team(DateRange $range, array $filters): array
    {
        $rows = $this->pool->query($range, $filters)->toBase()->whereNotNull('assigned_to')->groupBy('assigned_to')->selectRaw(
            "assigned_to, count(*) as leads, count(*) filter (where status = 'won') as won, coalesce(sum(booked_amount) filter (where status = 'won'), 0) as revenue,
             avg(extract(epoch from first_replied_at - created_at) / 60) filter (where first_replied_at is not null) as minutes,
             count(*) filter (where next_follow_up_at < now() and status not in ('won', 'lost', 'dormant')) as overdue",
        )->get()->keyBy('assigned_to');

        return User::query()->with('role')->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $rows->keys()))->orderBy('id')->get()->map(fn (User $user) => $user->brief() + [
            'role' => $user->role?->name, 'speciality' => $user->speciality, 'leads' => (int) ($rows[$user->id]->leads ?? 0), 'won' => (int) ($rows[$user->id]->won ?? 0),
            'revenue' => (float) ($rows[$user->id]->revenue ?? 0), 'overdue' => (int) ($rows[$user->id]->overdue ?? 0),
            'conversion' => ($rows[$user->id]->leads ?? 0) ? (int) round($rows[$user->id]->won / $rows[$user->id]->leads * 100) : null,
            'reply_minutes' => isset($rows[$user->id]->minutes) ? (int) round((float) $rows[$user->id]->minutes) : null,
        ])->sortByDesc('leads')->values()->all();
    }

    public function sources(DateRange $range, array $filters): array
    {
        $rows = $this->pool->query($range, $filters)->toBase()->groupBy('channel')->selectRaw("channel, count(*) as leads, count(*) filter (where status = 'won') as won")->orderByDesc('leads')->get();
        $total = $rows->sum('leads');

        return $rows->map(fn ($row) => [
            'key' => $row->channel, 'label' => Channel::from($row->channel)->label(), 'count' => (int) $row->leads, 'won' => (int) $row->won,
            'percent' => (int) round($row->leads / $total * 100), 'conversion' => (int) round($row->won / $row->leads * 100),
        ])->all();
    }

    public function destinations(DateRange $range, array $filters, int $limit = 6): array
    {
        $rows = $this->pool->query($range, $filters)->toBase()->whereNotNull('destination')->groupBy('destination')
            ->selectRaw("destination, count(*) as leads, count(*) filter (where status = 'won') as won, coalesce(sum(booked_amount) filter (where status = 'won'), 0) as revenue")
            ->orderByDesc('revenue')->orderByDesc('leads')->limit($limit)->get();
        $top = max(1, (float) $rows->max('revenue'));

        return $rows->map(fn ($row) => ['key' => $row->destination, 'label' => $row->destination, 'leads' => (int) $row->leads, 'won' => (int) $row->won, 'revenue' => (float) $row->revenue, 'percent' => (int) round($row->revenue / $top * 100)])->all();
    }

    public function money(DateRange $range, array $filters): array
    {
        $sum = fn (InvoiceStatus $status) => (float) $range->onTime(Invoice::query()->where('status', $status), $status === InvoiceStatus::Paid ? 'paid_at' : 'created_at')->sum('amount');
        $rows = [
            ['key' => 'collected', 'label' => 'Collected', 'amount' => $sum(InvoiceStatus::Paid)],
            ['key' => 'due', 'label' => 'Due', 'amount' => $sum(InvoiceStatus::Sent)],
            ['key' => 'draft', 'label' => 'Not sent yet', 'amount' => $sum(InvoiceStatus::Draft)],
            ['key' => 'pipeline', 'label' => 'Quoted to hot leads', 'amount' => (float) $this->pool->query($range, ['priority' => 'hot'] + $filters)->sum('quoted_amount')],
        ];
        $total = array_sum(array_column($rows, 'amount')) ?: 1;

        return array_map(fn (array $row) => $row + ['percent' => (int) round($row['amount'] / $total * 100)], $rows);
    }

    /** Enquiries and bookings for each week, oldest first. */
    public function weekly(int $weeks = 8, array $filters = []): array
    {
        $start = agency()->today()->startOfWeek()->subWeeks($weeks - 1);
        $zone = agency()->timezone;
        $rows = $this->pool->query(DateRange::of('custom', $start->toDateString()), $filters)->toBase()
            ->selectRaw("to_char(date_trunc('week', leads.created_at at time zone 'UTC' at time zone ?), 'YYYY-MM-DD') as week, count(*) as leads, count(won_at) as won", [$zone])->groupByRaw('1')->get()->keyBy('week');

        return array_map(function (int $i) use ($start, $rows) {
            $week = $start->addWeeks($i);

            return ['week' => $week->toDateString(), 'label' => $week->format('j M'), 'leads' => (int) ($rows[$week->toDateString()]->leads ?? 0), 'won' => (int) ($rows[$week->toDateString()]->won ?? 0)];
        }, range(0, $weeks - 1));
    }

    private function measure(DateRange $range, array $filters): array
    {
        $row = $this->pool->query($range, $filters)->toBase()->selectRaw("count(*) as leads, count(*) filter (where status = 'won') as sales, coalesce(sum(booked_amount) filter (where status = 'won'), 0) as revenue")->first();

        return [
            'leads' => (int) $row->leads, 'sales' => (int) $row->sales, 'revenue' => (float) $row->revenue,
            'conversion' => $row->leads ? (int) round($row->sales / $row->leads * 100) : null,
            'average' => $row->sales ? round($row->revenue / $row->sales) : null,
            'due' => (float) Invoice::query()->where('status', InvoiceStatus::Sent)->sum('amount'),
            'hot' => $this->pool->query($range, ['priority' => 'hot'] + $filters)->count(),
            'overdue' => $this->pool->atRisk($this->pool->query($range, $filters), 'overdue')->count(),
        ];
    }

    /** Leads that need someone today, the biggest first. */
    public function hotLeads(DateRange $range, array $filters, int $limit = 6): Builder
    {
        return $this->pool->query($range, ['priority' => 'hot'] + $filters)->with('assignee')->orderByRaw('quoted_amount desc nulls last')->limit($limit);
    }
}
