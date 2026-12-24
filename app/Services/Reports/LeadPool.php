<?php

namespace App\Services\Reports;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Enums\PipelineStage;
use App\Models\Lead;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Builder;

/**
 * The leads behind a report. Every figure on the Reports page can be opened as
 * a list, so the figure and the list must use the same rule: this one.
 */
class LeadPool
{
    /** What a lead's own actions say, not a score. */
    public const PRIORITIES = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold', 'won' => 'Converted'];

    public const FUNNEL = [
        'enquiry' => 'New enquiry', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'quoted' => 'Quote sent',
        'follow_up' => 'Follow-up', 'negotiation' => 'Negotiation', 'converted' => 'Converted', 'lost' => 'Lost',
    ];

    public const RISKS = ['due' => 'Due today', 'overdue' => 'Overdue', 'no_response' => 'No response', 'missed' => 'Missed'];

    private const PRIORITY_SQL = <<<'SQL'
        case when leads.status = 'won' then 'won'
             when leads.status in ('lost', 'dormant') then 'cold'
             when leads.status in ('negotiating', 'itinerary_sent') or leads.quoted_amount is not null then 'hot'
             when leads.status = 'ready_for_itinerary' or leads.last_inbound_at is not null then 'warm'
             else 'cold' end
    SQL;

    /** @param array<string, mixed> $filters team, stage, priority, source, destination, risk, lost, q */
    public function query(DateRange $range, array $filters = []): Builder
    {
        $query = $range->onTime(Lead::query(), 'leads.created_at');

        foreach (['team' => 'assigned_to', 'source' => 'channel', 'destination' => 'destination'] as $filter => $column) {
            filled($filters[$filter] ?? null) && $query->where("leads.{$column}", $filters[$filter]);
        }
        filled($filters['priority'] ?? null) && $query->whereRaw('('.self::PRIORITY_SQL.') = ?', [$filters['priority']]);
        filled($filters['stage'] ?? null) && $this->inStage($query, $filters['stage']);
        filled($filters['risk'] ?? null) && $this->atRisk($query, $filters['risk']);
        filled($filters['lost'] ?? null) && $query->where('leads.status', LeadStatus::Lost)->whereRaw("coalesce(leads.lost_reason, 'Not recorded') = ?", [$filters['lost']]);
        filled($filters['q'] ?? null) && $query->search($filters['q']);

        return $query;
    }

    public function inStage(Builder $query, string $stage): Builder
    {
        return match ($stage) {
            'contacted' => $query->whereNotNull('leads.first_replied_at'),
            'qualified' => $query->whereNotNull('leads.travel_date')->whereNotNull('leads.adults')->where(fn ($q) => $q->whereNotNull('leads.budget_per_person')->orWhereNotNull('leads.hotel_category')),
            'quoted' => $query->whereNotNull('leads.quoted_amount'),
            'follow_up' => $query->open()->whereNotNull('leads.next_follow_up_at'),
            'negotiation' => $query->where('leads.status', LeadStatus::Negotiating),
            'converted' => $query->where('leads.status', LeadStatus::Won),
            'lost' => $query->where('leads.status', LeadStatus::Lost),
            default => $query,
        };
    }

    public function atRisk(Builder $query, string $risk): Builder
    {
        $startOfToday = agency()->localTime(agency()->today()->toDateString());

        return match ($risk) {
            'due' => $query->open()->where('leads.next_follow_up_at', '>=', $startOfToday)->where('leads.next_follow_up_at', '<', $startOfToday->addDay()),
            'overdue' => $query->open()->where('leads.next_follow_up_at', '<', $startOfToday),
            'no_response' => $query->open()->whereNotNull('leads.last_outbound_at')->where(fn ($q) => $q->whereNull('leads.last_inbound_at')->orWhereColumn('leads.last_inbound_at', '<', 'leads.last_outbound_at')),
            'missed' => $query->where('leads.status', LeadStatus::Dormant),
            default => $query,
        };
    }

    /** @param ?string $sort A key of LeadList::SORTS, with a minus in front for the other way round. */
    public function sorted(Builder $query, ?string $sort): Builder
    {
        $down = str_starts_with((string) $sort, '-');
        $order = fn (array $values) => "array_position(array['".implode("','", $values)."']::text[], leads.%s::text)";
        $by = match (ltrim((string) $sort, '-')) {
            'name' => 'lower(leads.name)',
            'destination' => 'lower(leads.destination)',
            'priority' => "array_position(array['won','hot','warm','cold']::text[], ".self::PRIORITY_SQL.')',
            'status' => sprintf($order(array_column(LeadStatus::cases(), 'value')), 'status'),
            'pipeline' => sprintf($order(array_column(PipelineStage::cases(), 'value')), 'stage'),
            'owner' => '(select lower(users.name) from users where users.id = leads.assigned_to)',
            'value' => 'coalesce(leads.booked_amount, leads.quoted_amount)',
            'follow_up' => 'leads.next_follow_up_at',
            'source' => 'leads.channel',
            default => null,
        };

        return ($by ? $query->orderByRaw($by.($down ? ' desc' : ' asc').' nulls last') : $query->orderBy('leads.created_at', $sort === 'created' ? 'asc' : 'desc'))->orderByDesc('leads.id');
    }

    /** @return array<string, int> */
    public function byPriority(Builder $query): array
    {
        $counts = (clone $query)->toBase()->selectRaw('('.self::PRIORITY_SQL.') as priority, count(*) as total')->groupByRaw('1')->pluck('total', 'priority');

        return array_map(fn (string $key) => (int) ($counts[$key] ?? 0), array_combine(array_keys(self::PRIORITIES), array_keys(self::PRIORITIES)));
    }

    public function priorityOf(Lead $lead): string
    {
        return match (true) {
            $lead->status === LeadStatus::Won => 'won',
            $lead->status->isClosed() => 'cold',
            in_array($lead->status, [LeadStatus::Negotiating, LeadStatus::ItinerarySent], true), $lead->quoted_amount !== null => 'hot',
            $lead->status === LeadStatus::ReadyForItinerary, $lead->last_inbound_at !== null => 'warm',
            default => 'cold',
        };
    }

    public static function channels(): array
    {
        return array_map(fn (Channel $channel) => ['value' => $channel->value, 'label' => $channel->label()], Channel::cases());
    }
}
