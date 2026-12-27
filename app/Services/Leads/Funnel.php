<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Enums\TripStatus;
use App\Models\Call;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadPlan;
use App\Models\Outreach;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Task;
use App\Models\Trip;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The sales funnel board: four lanes of steps an agency can rename, reorder
 * and extend. Each lead can have its own copy with ticks, dates and owners.
 */
class Funnel
{
    public const LANES = [
        'win' => 'Win the traveller',
        'yes' => 'They said yes',
        'no' => 'Not yet',
        'loop' => 'Keep them coming back',
    ];

    private const STEPS = [
        'win' => [
            ['id' => 'ad', 'title' => 'Marketing or ad', 'hint' => 'Ads, reels and referrals', 'icon' => 'speakerphone'],
            ['id' => 'enquiry', 'title' => 'Enquiry arrives', 'hint' => 'WhatsApp, Instagram, email or call', 'icon' => 'inbox'],
            ['id' => 'qualified', 'title' => 'Questions answered', 'hint' => 'Dates, people and budget are known', 'icon' => 'message'],
            ['id' => 'itinerary', 'title' => 'Itinerary sent', 'hint' => 'Priced from approved rates', 'icon' => 'route'],
        ],
        'yes' => [
            ['id' => 'advance', 'title' => 'Advance paid', 'hint' => 'The booking is confirmed', 'icon' => 'credit-card'],
            ['id' => 'dates', 'title' => 'Dates locked', 'hint' => 'Fixed with the traveller', 'icon' => 'calendar-event'],
            ['id' => 'suppliers', 'title' => 'Hotels and permits held', 'hint' => 'Every supplier has confirmed', 'icon' => 'building'],
            ['id' => 'confirmation', 'title' => 'Confirmation sent', 'hint' => 'Voucher goes to the traveller', 'icon' => 'send'],
            ['id' => 'login', 'title' => 'Traveller opens the trip page', 'hint' => 'Sees the plan and asks for changes', 'icon' => 'user'],
            ['id' => 'signed', 'title' => 'Itinerary signed off', 'hint' => 'With a one-time code', 'icon' => 'lock'],
            ['id' => 'balance', 'title' => 'Full payment', 'hint' => 'Balance is cleared before travel', 'icon' => 'currency-rupee'],
            ['id' => 'travel', 'title' => 'Trip runs', 'hint' => 'On tour with live support', 'icon' => 'plane'],
        ],
        'no' => [
            ['id' => 'nudge', 'title' => 'First reminder', 'hint' => 'Automatic, on the same channel', 'icon' => 'clock'],
            ['id' => 'follow_up', 'title' => 'More reminders', 'hint' => 'After 1, 3 and 7 days', 'icon' => 'repeat'],
            ['id' => 'ai_call', 'title' => 'AI calls them', 'hint' => 'Recorded and summarised', 'icon' => 'phone'],
            ['id' => 'human', 'title' => 'A person calls', 'hint' => 'Assigned by hand', 'icon' => 'headset'],
        ],
        'loop' => [
            ['id' => 'feedback', 'title' => 'Feedback and review', 'hint' => 'Asked two days after they return', 'icon' => 'star'],
            ['id' => 'remarketing', 'title' => 'Remarketing', 'hint' => 'Season offers and wishes', 'icon' => 'mail'],
            ['id' => 'referral', 'title' => 'Referral', 'hint' => 'Brings the next traveller', 'icon' => 'gift'],
        ],
    ];

    public function __construct(private readonly LeadTimeline $timeline) {}

    /** @return array<string, array<int, array{id: string, title: string, hint: ?string, icon: string}>> */
    public function lanes(): array
    {
        return array_replace(self::STEPS, agency()->settings['funnel'] ?? []);
    }

    /** @param array<string, array<int, array<string, mixed>>>|null $lanes null puts the default steps back */
    public function save(?array $lanes): void
    {
        $settings = agency()->settings;
        unset($settings['funnel']);
        if ($lanes !== null) {
            foreach (array_keys(self::LANES) as $lane) {
                $settings['funnel'][$lane] = array_map(fn (array $step) => [
                    'id' => $step['id'] ?? 'step-'.Str::lower(Str::random(8)), 'title' => $step['title'],
                    'hint' => $step['hint'] ?? null, 'icon' => $step['icon'] ?? 'circle-dot',
                ], array_values($lanes[$lane] ?? []));
            }
        }
        agency()->update(['settings' => $settings]);
    }

    /**
     * How many leads passed each built-in step in a period. Steps an agency
     * adds itself are counted from the ticks on each lead's own plan.
     *
     * @return array<string, int>
     */
    public function counts(?CarbonInterface $since = null, ?CarbonInterface $until = null): array
    {
        $when = [$since ?? now()->subDays(90), $until ?? now()];
        $leads = fn () => Lead::query()->whereBetween('leads.created_at', $when);
        $trips = fn () => Trip::query()->whereBetween('trips.created_at', $when);
        $followUps = fn (array $rungs) => FollowUp::query()->whereIn('rung', $rungs)->whereIn('status', ['sent', 'done'])->whereBetween('completed_at', $when)->distinct()->count('lead_id');
        $calls = fn (string $by) => Call::query()->where('by', $by)->where('status', 'done')->whereBetween('started_at', $when)->distinct()->count('lead_id');

        $counts = [
            'ad' => $leads()->whereNotNull('campaign_id')->count(),
            'enquiry' => $leads()->count(),
            'qualified' => $leads()->whereNotNull('travel_date')->whereNotNull('adults')->where(fn ($q) => $q->whereNotNull('budget_per_person')->orWhereNotNull('hotel_category'))->count(),
            'itinerary' => $leads()->whereNotNull('quoted_amount')->count(),
            'advance' => $leads()->whereNotNull('won_at')->count(),
            'dates' => $trips()->booked()->count(),
            'suppliers' => $trips()->booked()->whereHas('items')->whereDoesntHave('items', fn ($q) => $q->whereIn('status', ['pending', 'requested']))->count(),
            'confirmation' => $trips()->booked()->whereHas('papers', fn ($q) => $q->where('kind', 'voucher'))->count(),
            'login' => $trips()->whereNotNull('itinerary_signed_at')->orWhere(fn ($q) => $q->whereBetween('trips.created_at', $when)->whereHas('itineraryVersion', fn ($v) => $v->whereNotNull('viewed_at')))->count(),
            'signed' => $trips()->whereNotNull('itinerary_signed_at')->count(),
            'balance' => $trips()->booked()->whereDoesntHave('invoices', fn ($q) => $q->unpaid())->count(),
            'travel' => $trips()->whereIn('status', [TripStatus::Travelling, TripStatus::Completed])->count(),
            'nudge' => $followUps(['first']),
            'follow_up' => $followUps(['second', 'third', 'final']),
            'ai_call' => $calls('ai'),
            'human' => $calls('human'),
            'feedback' => Review::query()->submitted()->whereBetween('submitted_at', $when)->count(),
            'remarketing' => Outreach::query()->whereBetween('sent_at', $when)->distinct()->count('customer_id'),
            'referral' => Referral::query()->whereBetween('created_at', $when)->where('status', '<>', 'asked')->count(),
        ];

        $plans = DB::table('lead_plans')->join('leads', 'leads.id', '=', 'lead_plans.lead_id')->whereBetween('leads.created_at', $when);
        if (DB::getDriverName() === 'mysql') {
            // JSON_TABLE cannot reliably reference a column of a merged tenant view.
            $steps = [];
            foreach ($plans->select('lead_plans.lanes')->cursor() as $plan) {
                foreach (json_decode($plan->lanes, true, flags: JSON_THROW_ON_ERROR) as $lane) {
                    foreach ($lane as $step) {
                        if ($step['done'] ?? false) {
                            $steps[$step['id']] = ($steps[$step['id']] ?? 0) + 1;
                        }
                    }
                }
            }
            $ticked = collect($steps);
        } else {
            $ticked = $plans
                ->crossJoin(DB::raw('lateral jsonb_each(lead_plans.lanes) lane'))->crossJoin(DB::raw('lateral jsonb_array_elements(lane.value) step'))
                ->whereRaw("(step->>'done')::boolean")->selectRaw("step->>'id' as id, count(*) as total")->groupByRaw("step->>'id'")->pluck('total', 'id');
        }

        return $counts + $ticked->map(fn ($n) => (int) $n)->all();
    }

    /** The lead's own copy of the board, made the first time someone changes it. */
    public function planFor(Lead $lead, ?Trip $trip = null): LeadPlan
    {
        $plan = $lead->plan ?? new LeadPlan(['lead_id' => $lead->id, 'rules' => []]);
        if (! $plan->exists) {
            $plan->lanes = $this->freshLanes($lead, $trip);
        }

        return $plan;
    }

    /**
     * Save a lead's own plan. A step with a date and time becomes a reminder for
     * the person it names, and follows the step when it is changed or ticked.
     *
     * @param  array{lanes?: array<string, array<int, array<string, mixed>>>, rules?: array<int, array{kind: string, text: string}>, busy_from?: ?string, busy_to?: ?string}  $data
     */
    public function savePlan(Lead $lead, array $data, User $by): LeadPlan
    {
        $plan = $this->planFor($lead, $lead->trip);
        $was = collect($plan->lanes)->flatten(1)->where('done', true)->pluck('id')->all();

        foreach ($data['lanes'] ?? [] as $lane => $steps) {
            $data['lanes'][$lane] = array_map(fn (array $step) => $this->withReminder($step, $lead, $by), array_values($steps));
        }
        $plan->fill(Arr::only($data, ['lanes', 'rules', 'busy_from', 'busy_to']))->save();

        collect($plan->lanes)->flatten(1)->filter(fn (array $step) => $step['done'] && ! in_array($step['id'], $was, true))
            ->each(fn (array $step) => $this->timeline->add($lead, 'step', "Step done: {$step['title']}", $step['note'] ?? null));

        return $plan;
    }

    private function withReminder(array $step, Lead $lead, User $by): array
    {
        $step = Arr::only($step, ['id', 'title', 'done', 'note', 'date', 'time', 'user_id', 'task_id']) + ['note' => null, 'date' => null, 'time' => null, 'user_id' => null, 'task_id' => null];
        $task = $step['task_id'] ? Task::query()->where('lead_id', $lead->id)->find($step['task_id']) : null;

        if ($step['done'] || ! $step['date'] || ! $step['time']) {
            $task && $task->done_at === null && ($step['done'] ? $task->update(['done_at' => now(), 'done_by' => $by->id]) : $task->delete());

            return ['task_id' => null] + $step;
        }

        $values = ['title' => $step['title'], 'note' => $step['note'], 'kind' => 'reminder', 'due_at' => agency()->localTime("{$step['date']} {$step['time']}"), 'assigned_to' => $step['user_id'] ?? $lead->assigned_to ?? $by->id];
        $task ? $task->update($values) : $task = $lead->tasks()->create($values + ['created_by' => $by->id]);

        return ['task_id' => $task->id] + $step;
    }

    /** @return array<string, array<int, array<string, mixed>>> the default steps, ticked from what already happened */
    public function freshLanes(Lead $lead, ?Trip $trip = null): array
    {
        $won = $lead->won_at !== null;
        $sent = $lead->followUps()->whereIn('status', ['sent', 'done'])->pluck('rung')->all();
        $done = array_keys(array_filter([
            'ad' => $lead->campaign_id !== null, 'enquiry' => true, 'qualified' => $lead->missingDetails() === [],
            'itinerary' => $lead->quoted_amount !== null, 'advance' => $won, 'dates' => $won,
            'signed' => (bool) $trip?->itinerary_signed_at, 'travel' => $trip !== null && in_array($trip->status, [TripStatus::Travelling, TripStatus::Completed], true),
            'nudge' => in_array('first', $sent, true), 'follow_up' => in_array('second', $sent, true),
        ]));

        return array_map(fn (array $steps) => array_map(fn (array $step) => [
            'id' => $step['id'], 'title' => $step['title'], 'done' => in_array($step['id'], $done, true),
            'note' => null, 'date' => null, 'time' => null, 'user_id' => null,
        ], $steps), $this->lanes());
    }

    /** Which lane matters now: win, yes, no or loop. */
    public function activeLane(Lead $lead, ?Trip $trip = null): ?string
    {
        return match (true) {
            $trip?->status === TripStatus::Completed => 'loop',
            $lead->won_at !== null, $lead->confirmed_at !== null => 'yes',
            $lead->status->isClosed() => null,
            in_array($lead->status, [LeadStatus::ItinerarySent, LeadStatus::Negotiating], true) => 'no',
            default => 'win',
        };
    }

    /** True when a time falls in the hours a traveller asked not to be called. */
    public function isBusy(LeadPlan $plan, string $time): bool
    {
        return $plan->busy_from !== null && $plan->busy_to !== null && $time >= substr($plan->busy_from, 0, 5) && $time < substr($plan->busy_to, 0, 5);
    }

    public function assigneeNames(LeadPlan $plan): array
    {
        $ids = collect($plan->lanes)->flatten(1)->pluck('user_id')->filter()->unique();

        return User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }
}
