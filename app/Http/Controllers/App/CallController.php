<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Call;
use App\Models\Lead;
use App\Models\User;
use App\Services\Ai\AiRunner;
use App\Services\Calls\CallDesk;
use App\Services\Leads\Funnel;
use App\Support\Download;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** Calls that AI or the team made, and the ones still planned. */
class CallController extends Controller
{
    public function __construct(private readonly CallDesk $desk) {}

    public function index(Request $request, AiRunner $ai): Response
    {
        $pick = fn (string $key, array $allowed) => in_array($request->query($key), $allowed, true) ? $request->query($key) : null;
        $filters = [
            'stage' => $pick('stage', array_keys(Call::STAGES)), 'by' => $pick('by', ['ai', 'human']), 'outcome' => $pick('outcome', array_keys(Call::OUTCOMES)),
            'interest' => $pick('interest', ['hot', 'warm', 'cold']), 'next' => $pick('next', ['none', 'promise']), 'q' => trim((string) $request->query('q')),
        ];

        return Inertia::render('calls/Index', [
            'filters' => $filters,
            'stages' => Call::STAGES,
            'amounts' => fn () => Call::query()->where('status', 'done')->select('stage', 'by')->selectRaw('count(*) as total')->groupBy('stage', 'by')->toBase()->get(),
            'promises' => fn () => $this->openPromises(Call::query())->count(),
            'calls' => fn () => $this->filtered($filters)->with(['lead', 'customer', 'user'])->orderByDesc('started_at')->paginate(12)->withQueryString()->through($this->row(...)),
            'planned' => fn () => Call::query()->with(['lead', 'customer', 'user'])->where('status', 'scheduled')->orderBy('scheduled_for')->limit(30)->get()->map($this->row(...)),
            'queue' => fn () => ['waiting' => $this->desk->waiting()->count(), 'from' => CallDesk::FROM_HOUR, 'to' => CallDesk::TO_HOUR, 'voice' => $ai->service('voice')?->only(['vendor', 'rate', 'unit', 'enabled'])],
            'rules' => fn () => agency()->setting('calls'),
            'team' => fn () => $this->team(), 'aims' => CallDesk::AIMS,
        ]);
    }

    public function show(Request $request, Call $call, Funnel $funnel): Response
    {
        $call->load(['lead.assignee.role', 'lead.plan', 'customer', 'user']);
        $lead = $call->lead;

        return Inertia::render('calls/Show', [
            'call' => $this->row($call) + $call->only(['mood', 'intent', 'budget_note', 'objection', 'accuracy', 'collected', 'missing', 'highlights', 'transcript', 'consent_given']) + ['recording' => $call->recording_path ? route('calls.recording', $call) : null],
            'person' => ['name' => $lead?->name ?? $call->customer?->name ?? 'Unknown', 'phone' => $lead?->phone ?? $call->customer?->phone, 'customer_id' => $call->customer?->trashed() ? null : $call->customer_id],
            'owner' => $lead?->assignee ? Present::person($lead->assignee) + ['role' => $lead->assignee->role?->name] : null,
            'others' => fn () => $lead ? Call::query()->with(['lead', 'customer', 'user'])->where('lead_id', $lead->id)->whereKeyNot($call->id)->orderByRaw('coalesce(started_at, scheduled_for) desc')->limit(5)->get()->map($this->row(...)) : [],
            'team' => fn () => array_map(fn (array $person) => $person + ['is_owner_of_lead' => $person['id'] === $lead?->assigned_to], $this->team()), 'aims' => CallDesk::AIMS,
            'busy' => $lead?->plan?->busy_from ? [substr($lead->plan->busy_from, 0, 5), substr($lead->plan->busy_to, 0, 5)] : null,
            'mayTransfer' => $lead !== null && $request->user()->canOpen('leads', 2),
        ]);
    }

    /** Plan a call. The time arrives on the agency's clock. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'], 'by' => ['required', Rule::in(['ai', 'human'])], 'user_id' => ['nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'at' => ['required', 'date_format:Y-m-d\TH:i'], 'aim' => ['required', 'string', 'max:200'], 'brief' => ['nullable', 'string', 'max:1000'], 'stage' => ['nullable', Rule::in(array_keys(Call::STAGES))],
        ], ['aim.required' => 'Say what the call is for.', 'at.*' => 'Pick a date and a time.']);
        $lead = Lead::query()->findOrFail($data['lead_id']);
        $call = $this->desk->schedule($lead, agency()->localTime($data['at']), array_filter($data, fn ($value) => $value !== null));

        return $this->done($data['by'] === 'ai' ? "AI will call {$lead->firstName()}." : 'The call is planned.', ['call_id' => $call->id]);
    }

    public function log(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lead_id' => ['required', 'exists:leads,id'], 'call_id' => ['nullable', 'exists:calls,id'], 'outcome' => ['required', Rule::in(array_keys(Call::OUTCOMES))],
            'interest' => ['nullable', Rule::in(['hot', 'warm', 'cold'])], 'minutes' => ['nullable', 'integer', 'min:0', 'max:300'],
            'brief' => ['nullable', 'required_if:outcome,connected', 'string', 'max:3000'], 'objection' => ['nullable', 'string', 'max:300'], 'promise' => ['nullable', 'string', 'max:300'],
            'next_step' => ['nullable', 'string', 'max:200'], 'next_step_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], ['brief.required_if' => 'Write one line about what was said.']);
        $lead = Lead::query()->findOrFail($data['lead_id']);
        $minutes = (int) ($data['minutes'] ?? 0);
        $this->desk->log($lead, [
            'next_step_at' => isset($data['next_step_at']) ? agency()->localTime($data['next_step_at']) : null, 'duration_seconds' => $minutes * 60, 'started_at' => now()->subMinutes($minutes),
        ] + $data, $request->user(), isset($data['call_id']) ? Call::query()->find($data['call_id']) : null);

        return $this->done('The call is saved.');
    }

    /** A promise that was kept, or a new next step. */
    public function update(Request $request, Call $call): RedirectResponse
    {
        $data = $request->validate(['promise_kept' => ['sometimes', 'boolean'], 'next_step' => ['sometimes', 'nullable', 'string', 'max:200'], 'next_step_at' => ['sometimes', 'nullable', 'date_format:Y-m-d\TH:i']]);
        $changes = array_intersect_key($data, ['next_step' => 1]);
        if (array_key_exists('next_step_at', $data)) {
            $changes['next_step_at'] = $data['next_step_at'] ? agency()->localTime($data['next_step_at']) : null;
        }
        if (array_key_exists('promise_kept', $data)) {
            $changes['promise_kept_at'] = $data['promise_kept'] ? now() : null;
        }
        $call->update($changes);

        return $this->done('Saved.');
    }

    public function place(Call $call): RedirectResponse
    {
        $this->desk->placeNow($call);

        return $this->done($call->status === 'done' ? 'The call is done. Here is what was said.' : 'AI is calling now.');
    }

    public function cancel(Call $call): RedirectResponse
    {
        $this->desk->cancel($call->loadMissing('lead'));

        return $this->done('The call is cancelled.');
    }

    public function queue(): RedirectResponse
    {
        $planned = $this->desk->runQueue();

        return $this->done(match ($planned) {
            0 => 'Nobody is waiting for a call.',
            1 => 'One AI call is planned.',
            default => "{$planned} AI calls are planned, ten minutes apart.",
        });
    }

    public function recording(Call $call): FileResponse
    {
        abort_if($call->recording_path === null, 404);

        return Download::stored($call->recording_path, "{$call->ref}.".pathinfo($call->recording_path, PATHINFO_EXTENSION));
    }

    private function filtered(array $filters): Builder
    {
        $query = Call::query()->where('status', 'done');
        foreach (['stage', 'by', 'outcome', 'interest'] as $column) {
            $query->when($filters[$column], fn ($q, $value) => $q->where($column, $value));
        }
        $like = "%{$filters['q']}%";
        $digits = preg_replace('/\D+/', '', $filters['q']);

        return $query->when($filters['next'] === 'none', fn ($q) => $q->whereNull('next_step'))
            ->when($filters['next'] === 'promise', fn ($q) => $this->openPromises($q))
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('ref', $like)->orWhereLike('brief', $like)
                ->orWhereHas('lead', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', $like)->orWhereLike('destination', $like)->when(strlen($digits) >= 4, fn ($q) => $q->orWhereLike('phone_norm', "%{$digits}%"))))));
    }

    private function openPromises(Builder $query): Builder
    {
        return $query->where('status', 'done')->whereNotNull('promise')->whereNull('promise_kept_at');
    }

    private function row(Call $call): array
    {
        return Present::call($call) + ['name' => $call->lead?->name ?? $call->customer?->name ?? 'Unknown', 'destination' => $call->lead?->destination, 'lead' => $call->lead?->only(['id', 'name', 'phone'])];
    }

    private function team(): array
    {
        return User::query()->with('role')->where('is_active', true)->orderBy('name')->get()->map(fn (User $user) => Present::person($user) + ['role' => $user->role?->name, 'speciality' => $user->speciality])->all();
    }
}
