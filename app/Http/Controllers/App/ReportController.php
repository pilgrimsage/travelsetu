<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\SavedReport;
use App\Models\User;
use App\Services\Activity;
use App\Services\Reports\CustomerReport;
use App\Services\Reports\LeadList;
use App\Services\Reports\LeadPool;
use App\Services\Reports\ProfitReport;
use App\Services\Reports\ReportBuilder;
use App\Support\DateRange;
use App\Support\Download;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * Reports. Every number opens the leads behind it, with the same filters, so
 * a figure can always be checked against real names.
 */
class ReportController extends Controller
{
    private const TABS = ['overview', 'customers', 'sales', 'leads', 'team', 'profit', 'custom', 'everyone'];

    /** What is worked out for each tab. */
    private const PARTS = [
        'overview' => ['metrics', 'funnel', 'priorities', 'team', 'risks', 'lostReasons', 'sources', 'destinations', 'money', 'hot'],
        'customers' => ['customers', 'sources', 'destinations'],
        'sales' => ['metrics', 'funnel', 'weekly', 'destinations', 'money', 'hot'],
        'leads' => ['priorities', 'risks', 'lostReasons', 'weekly', 'sources', 'hot'],
        'team' => ['team'],
    ];

    private const FILTERS = ['team', 'stage', 'priority', 'source', 'destination', 'risk', 'lost', 'q'];

    public function __construct(
        private readonly ReportBuilder $reports,
        private readonly LeadPool $pool,
        private readonly LeadList $list,
        private readonly ProfitReport $profit,
        private readonly CustomerReport $customers,
    ) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overview';
        $range = DateRange::fromRequest($request, 'last_90');
        $filters = $this->filters($request->query());

        return Inertia::render('reports/Index', [
            'tab' => $tab, 'range' => $range->toArray(), 'filters' => $filters, 'options' => fn () => $this->options(),
            'data' => fn () => collect(self::PARTS[$tab] ?? [])->mapWithKeys(fn (string $part) => [$part => $this->part($part, $range, $filters)])->all(),
            'profit' => fn () => $tab === 'profit' && $this->seesProfit($request) ? $this->profit->build($range) : null,
            'saved' => fn () => $tab === 'custom' && agency()->allows('reports.advanced') ? $this->savedReports($request->user()) : null,
            'rows' => fn () => $tab === 'everyone' ? $this->rows($request, $range, $filters) : null,
            'matching' => fn () => $tab === 'custom' ? $this->pool->query($range, $filters)->count() : null,
        ]);
    }

    /** The leads behind one number, or a saved report. */
    public function leads(Request $request): Response
    {
        $saved = $request->query('saved') && agency()->allows('reports.advanced') ? SavedReport::query()->with('user')->findOrFail((int) $request->query('saved')) : null;
        $range = DateRange::fromRequest($request, 'last_90');
        $filters = $this->filters($request->query());

        return Inertia::render('reports/Leads', [
            'range' => $range->toArray(), 'filters' => $filters, 'options' => fn () => $this->options(),
            'saved' => $saved ? $this->savedReport($saved, $request->user()) : null,
            'metrics' => fn () => $saved ? Arr::only($this->reports->metrics($range, $filters), $saved->config['metrics']) : null,
            'rows' => fn () => $this->rows($request, $range, $filters),
        ]);
    }

    public function export(Request $request, string $kind): FileResponse
    {
        if ($kind === 'profit') {
            return $this->exportProfit($request);
        }
        $saved = $kind === 'custom' || $request->query('saved') ? SavedReport::query()->findOrFail((int) $request->query('saved')) : null;
        abort_if($saved && ! agency()->allows('reports.advanced'), 403);
        // "custom" is the report as it was saved. "leads" is what is on the screen, with the columns of a saved report if one is open.
        $config = $kind === 'custom' ? $saved->config['filters'] : $request->query();
        $range = DateRange::of($config['range'] ?? 'last_90', $config['from'] ?? null, $config['to'] ?? null);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $query = $this->pool->sorted($this->pool->query($range, $this->filters($config)), $request->query('sort'));
        $title = $saved?->name ?? 'Leads';
        Activity::log('reports.exported', "{$title}: ".Str::plural('lead', $query->count(), true).' downloaded.');
        $bytes = $this->list->export($query, $title, $saved?->config['columns'] ?? [], $format);

        return Download::made($bytes, Str::slug($title) ?: 'report', $format);
    }

    public function save(Request $request): RedirectResponse
    {
        abort_unless(agency()->allows('reports.advanced'), 403, 'Custom reports are part of the Scale plan.');
        $data = $request->validate([
            'id' => ['nullable', 'integer', Rule::exists('saved_reports', 'id')],
            'name' => ['required', 'string', 'max:80'],
            'metrics' => ['required', 'array'], 'metrics.*' => [Rule::in(array_keys(ReportBuilder::METRICS))],
            'columns' => ['required', 'array'], 'columns.*' => [Rule::in(array_keys(LeadList::COLUMNS))],
            'filters' => ['array'],
            'filters.range' => ['nullable', Rule::in(array_keys(DateRange::NAMES))],
            'filters.from' => ['nullable', 'date_format:Y-m-d'], 'filters.to' => ['nullable', 'date_format:Y-m-d'],
        ], ['name.required' => 'Give the report a name.', 'metrics.required' => 'Pick at least one number.', 'columns.required' => 'Pick at least one column.']);
        $report = isset($data['id']) ? SavedReport::query()->findOrFail($data['id']) : new SavedReport(['user_id' => $request->user()->id]);
        abort_if($report->exists && ! $this->mayChange($report, $request->user()), 403, 'Only the person who made this report can change it.');

        $filters = (array) $request->input('filters', []);
        $report->fill(['name' => $data['name'], 'config' => [
            // In the order they are offered, not the order they were ticked.
            'metrics' => array_values(array_intersect(array_keys(ReportBuilder::METRICS), $data['metrics'])),
            'columns' => array_values(array_intersect(array_keys(LeadList::COLUMNS), $data['columns'])),
            'filters' => array_filter(Arr::only($data['filters'] ?? [], ['range', 'from', 'to']) + $this->filters($filters)),
        ]])->save();

        return $this->done($report->wasRecentlyCreated ? "“{$report->name}” is saved." : "“{$report->name}” is updated.", ['saved' => $report->id]);
    }

    public function forget(Request $request, SavedReport $report): RedirectResponse
    {
        abort_unless($this->mayChange($report, $request->user()), 403, 'Only the person who made this report can delete it.');
        $report->delete();

        return $this->done("“{$report->name}” is deleted.");
    }

    private function part(string $part, DateRange $range, array $filters): array
    {
        return match ($part) {
            'customers' => $this->customers->build($range, $filters),
            'weekly' => $this->reports->weekly(12, $filters),
            'hot' => $this->reports->hotLeads($range, $filters)->get()->map(fn (Lead $lead) => [
                'id' => $lead->id, 'name' => $lead->name, 'destination' => $lead->destination, 'status' => $lead->status->value, 'owner' => $lead->assignee?->name,
                'value' => $lead->quoted_amount, 'next' => $lead->next_action ?? $lead->ai_suggestion, 'follow_up' => $lead->next_follow_up_at?->toIso8601String(),
            ])->all(),
            default => $this->reports->{$part}($range, $filters),
        };
    }

    private function rows(Request $request, DateRange $range, array $filters): array
    {
        $sort = (string) $request->query('sort');
        $page = LeadList::with($this->pool->sorted($this->pool->query($range, $filters), $sort))->paginate(25)->withQueryString()->through($this->list->row(...));

        return ['sort' => $sort ?: '-created', 'page' => $page];
    }

    /** @return array<string, string> Only known filters with a usable value. */
    private function filters(array $input): array
    {
        $allowed = ['stage' => LeadPool::FUNNEL, 'priority' => LeadPool::PRIORITIES, 'risk' => LeadPool::RISKS];

        return collect($input)->only(self::FILTERS)->filter(fn ($value, string $key) => is_scalar($value) && filled($value)
            && (! isset($allowed[$key]) || isset($allowed[$key][$value])) && ($key !== 'team' || ctype_digit((string) $value)))
            ->map(fn ($value) => Str::limit((string) $value, 150, ''))->all();
    }

    private function options(): array
    {
        $pairs = fn (array $list) => collect($list)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all();

        return [
            'team' => User::query()->whereIn('id', Lead::query()->select('assigned_to'))->orWhere(fn (Builder $q) => $q->where('agency_id', agency()->id)->where('is_active', true)->where('takes_leads', true))->orderBy('name')->get(['id', 'name'])->map(fn (User $user) => ['value' => (string) $user->id, 'label' => $user->name])->all(),
            'stages' => $pairs(LeadPool::FUNNEL), 'priorities' => $pairs(LeadPool::PRIORITIES), 'risks' => $pairs(LeadPool::RISKS), 'sources' => LeadPool::channels(),
            'destinations' => Lead::query()->whereNotNull('destination')->distinct()->orderBy('destination')->limit(300)->pluck('destination')->all(),
            'metrics' => $pairs(ReportBuilder::METRICS), 'columns' => $pairs(LeadList::COLUMNS),
        ];
    }

    private function savedReports(User $user): array
    {
        return SavedReport::query()->with('user')->orderBy('name')->get()->map(function (SavedReport $report) use ($user) {
            $filters = $report->config['filters'];
            $range = DateRange::of($filters['range'] ?? 'last_90', $filters['from'] ?? null, $filters['to'] ?? null);

            return $this->savedReport($report, $user) + ['count' => $this->pool->query($range, $this->filters($filters))->count(), 'period' => $range->label()];
        })->all();
    }

    private function savedReport(SavedReport $report, User $user): array
    {
        return ['id' => $report->id, 'name' => $report->name, 'by' => $report->user?->name, 'updated_at' => $report->updated_at->toIso8601String(), 'may_change' => $this->mayChange($report, $user)] + $report->config;
    }

    private function mayChange(SavedReport $report, User $user): bool
    {
        return $report->user_id === $user->id ? $user->canOpen('reports', 2) : $user->canOpen('reports', 3);
    }

    /** What a trip leaves over is for people who may approve payments. */
    private function seesProfit(Request $request): bool
    {
        return agency()->allows('reports.advanced') && $request->user()->canOpen('payments', 3);
    }

    private function exportProfit(Request $request): FileResponse
    {
        abort_unless($this->seesProfit($request), 403);
        $report = $this->profit->build(DateRange::fromRequest($request, 'last_90'));
        $line = fn (array $row) => [$row['sell'], $row['cost'], $row['extras'], $row['refunds'], $row['keep'], $row['margin']];
        $rows = array_map(fn (array $trip) => [$trip['customer'], $trip['title'], $trip['starts_on'], ...($trip['is_priced'] ? $line($trip) : [$trip['sell'] ?: '', $trip['cost'] ?: '', '', '', 'Not priced yet', ''])], $report['trips']);
        Activity::log('reports.exported', 'Profit and loss was downloaded.');

        return Download::sheet([['Customer', 'Trip', 'Departs', 'Sold', 'Cost', 'Extra charges', 'Refunds and discounts', 'You kept', 'Margin %'], ...$rows, ['Total', '', '', ...$line($report['total'])]], 'Profit and loss', 'profit-and-loss');
    }
}
