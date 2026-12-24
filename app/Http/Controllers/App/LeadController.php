<?php

namespace App\Http\Controllers\App;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Requests\LeadRequest;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\User;
use App\Services\Activity;
use App\Services\Leads\LeadDesk;
use App\Services\Leads\LeadIntake;
use App\Services\Leads\LeadRecord;
use App\Services\Leads\LeadTable;
use App\Services\Reports\LeadList;
use App\Support\DateRange;
use App\Support\Download;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

class LeadController extends Controller
{
    public function index(Request $request, LeadTable $table): Response
    {
        $range = DateRange::fromRequest($request, 'all');
        $filters = $this->filters($request);
        $tab = in_array($request->query('tab'), ['b2b', 'insights'], true) ? $request->query('tab') : 'all';
        $listFilters = $tab === 'b2b' ? ['label' => 'b2b'] + $filters : $filters;

        return Inertia::render('leads/Index', [
            'range' => $range->toArray(),
            'filters' => $filters,
            'tab' => $tab,
            'numbers' => fn () => $table->numbers($range, $listFilters),
            'b2bCount' => fn () => Lead::query()->whereJsonContains('labels', 'b2b')->count(),
            'leads' => fn () => $tab === 'insights' ? null : $table->sorted($table->query($range, $listFilters)->with(LeadTable::relations()), $filters['sort'])
                ->paginate($request->integer('per_page') ? min(100, max(10, $request->integer('per_page'))) : 10)->withQueryString()->through($table->row(...)),
            'insights' => fn () => $tab === 'insights' ? $table->insights($range, $filters) : null,
            'options' => fn () => self::options(),
        ]);
    }

    /** Is this person already in the book? Asked while someone types a new lead. */
    public function check(Request $request, LeadIntake $intake): JsonResponse
    {
        $lead = $intake->duplicatesOf($request->query('phone'), $request->query('email'));

        return response()->json(['lead' => $lead ? [
            'id' => $lead->id, 'ref' => $lead->ref, 'name' => $lead->name, 'status' => $lead->status->label(), 'destination' => $lead->destination,
            'created_at' => $lead->created_at, 'url' => route('leads.show', $lead),
        ] : null]);
    }

    /** One lead is for everyone who can open it. A list of travellers only leaves with someone we trust with it. */
    public function export(Request $request, LeadTable $table, LeadList $list): FileResponse
    {
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $ids = array_map('intval', array_slice(array_filter(explode(',', $request->string('ids'))), 0, 1000));
        abort_unless(count($ids) === 1 || $request->user()->canOpen('leads', 3), 403);
        $query = $ids !== []
            ? Lead::query()->whereIn('id', $ids)
            : $table->query(DateRange::fromRequest($request, 'all'), $this->filters($request));
        Activity::log('leads.exported', "{$query->count()} leads were downloaded.");

        return Download::made($list->export($query, 'Leads', array_keys(LeadList::COLUMNS), $format), 'leads', $format);
    }

    public function store(LeadRequest $request, LeadIntake $intake): RedirectResponse
    {
        $lead = $intake->capture($request->details() + ['created_by' => $request->user()->id]);

        return redirect()->route('leads.show', $lead)->with('success', "{$lead->name} was added.");
    }

    public function show(Request $request, Lead $lead, LeadRecord $record): Response
    {
        $tab = in_array($request->query('tab'), LeadRecord::TABS, true) ? $request->query('tab') : 'overview';

        return Inertia::render('leads/Show', [
            'lead' => fn () => $record->header($lead),
            'tab' => $tab,
            'data' => fn () => $record->tab($lead, $tab, $request->user()),
            'tabCounts' => fn () => $record->counts($lead),
            'options' => fn () => self::options() + $record->options($lead),
        ]);
    }

    public function update(LeadRequest $request, Lead $lead, LeadIntake $intake): RedirectResponse
    {
        $intake->revise($lead, $request->details());

        return $this->done('Saved.');
    }

    public function bulk(Request $request, LeadDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['assign', 'lost', 'delete'])],
            'user_id' => ['required_if:action,assign', 'nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'reason' => ['required_if:action,lost', 'nullable', 'string', 'max:255'],
        ], ['user_id.required_if' => 'Choose who takes these leads.', 'reason.required_if' => 'Choose why they were lost.']);
        if ($data['action'] === 'delete') {
            Gate::authorize('page', ['leads', 3]);
        }

        $done = 0;
        $skipped = 0;
        $to = $data['action'] === 'assign' ? User::query()->findOrFail($data['user_id']) : null;
        foreach (Lead::query()->whereIn('id', $data['ids'])->get() as $lead) {
            try {
                match ($data['action']) {
                    'assign' => $desk->transfer($lead, $to, $data['reason'] ?? 'Shared out from the leads list'),
                    'lost' => $desk->markLost($lead, $data['reason']),
                    'delete' => $this->remove($lead),
                };
                $done++;
            } catch (UserFacing) {
                $skipped++;
            }
        }
        $words = ['assign' => "moved to {$to?->name}", 'lost' => 'marked lost', 'delete' => 'deleted'][$data['action']];

        return $this->done("{$done} ".($done === 1 ? 'lead was' : 'leads were')." {$words}.".($skipped ? " {$skipped} could not be changed, because they are booked or already there." : ''));
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        $this->remove($lead);

        return redirect()->route('leads.index')->with('success', "{$lead->name} was deleted.");
    }

    private function remove(Lead $lead): void
    {
        if ($lead->trips()->exists()) {
            throw new UserFacing('This lead has a booking, so it can’t be deleted.');
        }
        $lead->conversations()->update(['lead_id' => null]);
        $lead->delete();
        Activity::log('lead.deleted', "{$lead->name} ({$lead->ref}) was deleted.");
    }

    private function filters(Request $request): array
    {
        $filters = array_map(fn ($value) => is_string($value) ? $value : null, $request->only(['q', 'show', 'channel', 'status', 'agent', 'label', 'stage', 'temperature', 'destination', 'campaign', 'sort']));

        return array_replace(array_fill_keys(['q', 'show', 'channel', 'status', 'agent', 'label', 'stage', 'temperature', 'destination', 'campaign', 'sort'], null), $filters, ['duplicates' => $request->boolean('duplicates')]);
    }

    public static function options(): array
    {
        return [
            'agents' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all(),
            'channels' => LeadTable::channelOptions(),
            'destinations' => Lead::query()->whereNotNull('destination')->distinct()->orderBy('destination')->limit(200)->pluck('destination')->all(),
            'campaigns' => Campaign::query()->orderByDesc('id')->limit(100)->pluck('name', 'id')->all(),
            'lostReasons' => LeadDesk::LOST_REASONS,
            // The ones that the agency's own rules gave.
            'labels' => Lead::query()->selectRaw('distinct jsonb_array_elements_text(labels) as label')->toBase()->pluck('label')->diff([...array_keys(LeadDesk::LABELS), 'retarget', 'referral'])->sort()->values()->all(),
        ];
    }
}
