<?php

namespace App\Services\Leads;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Services\Reports\LeadPool;
use App\Services\Reports\ReportBuilder;
use App\Services\Trips\TripReadiness;
use App\Support\DateRange;
use App\Support\Sql;
use Illuminate\Database\Eloquent\Builder;

/** The Leads page: its rows, its numbers and its insights. */
class LeadTable
{
    public const SORTS = ['newest' => 'Newest first', 'follow_up' => 'Next follow-up', 'travel' => 'Travel date', 'value' => 'Value', 'score' => 'Score', 'name' => 'Name'];

    private const AI_REPLIED = "exists (select 1 from conversations c join messages m on m.conversation_id = c.id where c.lead_id = leads.id and m.author = 'ai' and m.direction = 'out' and m.status <> 'draft')";

    private const QUALIFIED = '(leads.travel_date is not null and leads.adults is not null and (leads.budget_per_person is not null or leads.hotel_category is not null))';

    private const CALL_NOW = "exists (select 1 from follow_ups f where f.lead_id = leads.id and f.status = 'pending' and f.mode = 'manual' and f.due_at <= now())";

    private const STAGE = <<<'SQL'
        case when leads.status in ('lost', 'dormant') then 0
             when exists (select 1 from trips t where t.lead_id = leads.id and t.deleted_at is null and t.status in ('travelling', 'completed')) then 4
             when leads.status = 'won' or exists (select 1 from trips t where t.lead_id = leads.id and t.deleted_at is null and t.status in ('preparing', 'ready')) then 3
             when leads.status in ('itinerary_sent', 'negotiating') then 2
             else 1 end
    SQL;

    public function __construct(
        private readonly LeadPool $pool,
        private readonly LeadJourney $journey,
        private readonly LeadScore $score,
        private readonly ReportBuilder $reports,
    ) {}

    /** @param array<string, mixed> $filters show, channel, status, agent, label, stage, temperature, destination, campaign, duplicates, q */
    public function query(DateRange $range, array $filters): Builder
    {
        $query = $range->onTime(Lead::query(), 'leads.created_at')->search($filters['q'] ?? null);

        foreach (['channel' => 'channel', 'status' => 'status', 'temperature' => 'temperature', 'destination' => 'destination'] as $filter => $column) {
            filled($filters[$filter] ?? null) && $query->where("leads.{$column}", $filters[$filter]);
        }
        if (filled($filters['agent'] ?? null)) {
            $filters['agent'] === 'none' ? $query->whereNull('leads.assigned_to') : $query->where('leads.assigned_to', (int) $filters['agent']);
        }
        filled($filters['campaign'] ?? null) && $query->where('leads.campaign_id', (int) $filters['campaign']);
        filled($filters['label'] ?? null) && $query->whereJsonContains('leads.labels', $filters['label']);
        filled($filters['stage'] ?? null) && $query->whereRaw('('.self::STAGE.') = ?', [(int) $filters['stage']]);
        if ($filters['duplicates'] ?? false) {
            $query->whereRaw('exists (select 1 from leads d where d.id <> leads.id and d.deleted_at is null and (d.phone_norm = leads.phone_norm or d.email = leads.email))');
        }

        return match ($filters['show'] ?? null) {
            'ai' => $query->whereRaw(self::AI_REPLIED),
            'qualified' => $query->whereRaw(self::QUALIFIED),
            'booked' => $query->where('leads.status', LeadStatus::Won),
            'lost' => $query->where('leads.status', LeadStatus::Lost),
            'call' => $query->open()->whereRaw(self::CALL_NOW),
            default => $query,
        };
    }

    public function sorted(Builder $query, ?string $sort): Builder
    {
        $query = match ($sort) {
            'follow_up' => $query->orderByRaw('leads.next_follow_up_at is null, leads.next_follow_up_at asc'),
            'travel' => $query->orderByRaw('leads.travel_date is null, leads.travel_date asc'),
            'value' => $query->orderByRaw('coalesce(leads.booked_amount, leads.quoted_amount, leads.budget_per_person * (coalesce(leads.adults, 0) + leads.children)) is null, coalesce(leads.booked_amount, leads.quoted_amount, leads.budget_per_person * (coalesce(leads.adults, 0) + leads.children)) desc'),
            'score' => $query->orderByDesc('leads.score'),
            'name' => $query->orderBy('leads.name'),
            default => $query,
        };

        return $query->orderByDesc('leads.created_at')->orderByDesc('leads.id');
    }

    /** The five cards and the four stages. They follow the filters, but not the card that is open. */
    public function numbers(DateRange $range, array $filters): array
    {
        unset($filters['show'], $filters['stage']);
        $row = $this->query($range, $filters)->toBase()->selectRaw(
            'count(*) as total, count(case when '.self::AI_REPLIED.' then 1 end) as ai, count(case when '.self::QUALIFIED." then 1 end) as qualified,
             count(case when leads.status = 'won' then 1 end) as booked, count(case when leads.status = 'lost' then 1 end) as lost,
             count(case when leads.status in ('new', 'info_pending', 'ready_for_itinerary', 'itinerary_sent', 'negotiating') and ".self::CALL_NOW.' then 1 end) as call_count',
        )->first();
        $soon = agency()->today()->addDays(30)->toDateString();
        $stages = $this->query($range, $filters)->toBase()->selectRaw(
            '('.self::STAGE.") as stage, count(*) as total,
             count(case when leads.status = 'ready_for_itinerary' then 1 end) as to_quote,
             count(case when leads.confirmed_at is not null and leads.won_at is null then 1 end) as to_pay,
             count(case when exists (select 1 from trips t where t.lead_id = leads.id and t.status in ('preparing', 'ready') and t.starts_on <= ?) then 1 end) as leaving,
             count(case when exists (select 1 from trips t where t.lead_id = leads.id and t.status = 'completed' and not exists (select 1 from reviews r where r.trip_id = t.id and r.submitted_at is not null)) then 1 end) as to_review", [$soon],
        )->groupByRaw('1')->get()->keyBy('stage');
        $notes = [1 => ['to_quote', 'ready to quote'], 2 => ['to_pay', 'waiting for the advance'], 3 => ['leaving', 'leave within 30 days'], 4 => ['to_review', 'without a review yet']];

        return [
            'total' => (int) $row->total, 'ai' => (int) $row->ai, 'qualified' => (int) $row->qualified, 'booked' => (int) $row->booked, 'lost' => (int) $row->lost, 'call' => (int) $row->call_count,
            'stages' => array_map(fn (int $stage) => [
                'stage' => $stage, 'name' => LeadJourney::STAGES[$stage]['name'], 'team' => LeadJourney::STAGES[$stage]['team'],
                'count' => (int) ($stages[$stage]->total ?? 0), 'note' => (int) ($stages[$stage]->{$notes[$stage][0]} ?? 0).' '.$notes[$stage][1],
            ], array_keys(LeadJourney::STAGES)),
        ];
    }

    public static function relations(): array
    {
        return [
            'assignee:id,name', 'customer', 'trip' => fn ($q) => $q->with([...TripReadiness::WITH, 'review']),
            'followUps' => fn ($q) => $q->where('status', 'pending')->orderBy('due_at'),
        ];
    }

    public function row(Lead $lead): array
    {
        $gates = $this->journey->gates($lead, $lead->trip);
        $activity = collect([$lead->last_inbound_at, $lead->last_outbound_at, $lead->created_at])->filter()->max();

        return [
            'id' => $lead->id, 'ref' => $lead->ref, 'name' => $lead->name, 'phone' => $lead->phone, 'email' => $lead->email, 'channel' => $lead->channel->value,
            'labels' => $lead->labels, 'destination' => $lead->destination, 'nights' => $lead->nights, 'people' => $lead->people(), 'travel_date' => $lead->travel_date?->toDateString(),
            'value' => $lead->value(), 'is_quoted' => $lead->quoted_amount !== null || $lead->booked_amount !== null,
            'status' => $lead->status->value, 'lost_reason' => $lead->lost_reason, 'is_open' => $lead->status->isOpen(),
            'stage' => $this->journey->position($lead, $lead->trip), 'gates' => $gates,
            'score' => $lead->score, 'temperature' => $lead->temperature, 'parts' => $this->score->parts($lead),
            'agent' => $lead->assignee?->only(['id', 'name']), 'activity' => $activity, 'follow_up' => self::followUp($lead->followUps->first()),
            'needs_human' => $lead->needs_human ? ($lead->needs_human_reason ?? 'Needs a person') : null,
        ];
    }

    public static function followUp(?FollowUp $followUp): ?array
    {
        if ($followUp === null) {
            return null;
        }
        $keys = array_column(config('travelsetu.ladder'), 'key');

        return [
            'id' => $followUp->id, 'at' => $followUp->due_at, 'mode' => $followUp->mode, 'label' => FollowUpLadder::rung($followUp->rung)['label'],
            'step' => (int) array_search($followUp->rung, $keys, true) + 1, 'of' => count($keys), 'is_late' => $followUp->due_at->isPast(),
        ];
    }

    public function insights(DateRange $range, array $filters): array
    {
        $pool = ['team' => is_numeric($filters['agent'] ?? null) ? $filters['agent'] : null, 'source' => $filters['channel'] ?? null, 'destination' => $filters['destination'] ?? null, 'q' => $filters['q'] ?? null];
        $steps = [['label' => 'Enquiries', 'stage' => null], ['label' => 'Answered', 'stage' => 'contacted'], ['label' => 'Quote sent', 'stage' => 'quoted'], ['label' => 'Booked', 'stage' => 'converted']];
        $from = agency()->today()->subDays(13);
        $days = $this->pool->query(DateRange::of('custom', $from->toDateString(), agency()->today()->toDateString()), $pool)->toBase()
            ->selectRaw(Sql::leadPeriod($from, 14, 1).' as day, channel, count(*) as total')->groupByRaw('1, 2')->get()->groupBy('day');

        return [
            'sources' => $this->reports->sources($range, $pool),
            'daily' => array_map(fn (int $i) => [
                'day' => $from->addDays($i)->toDateString(),
                'values' => ($days[$from->addDays($i)->toDateString()] ?? collect())->mapWithKeys(fn ($row) => [$row->channel => (int) $row->total])->all(),
            ], range(0, 13)),
            'funnel' => array_map(fn (array $step) => ['label' => $step['label'], 'value' => $this->pool->query($range, $pool + ['stage' => $step['stage']])->count()], $steps),
            'lost' => $this->reports->lostReasons($range, $pool),
        ];
    }

    public static function channelOptions(): array
    {
        return array_map(fn (Channel $c) => ['value' => $c->value, 'label' => $c->label()], Channel::cases());
    }
}
