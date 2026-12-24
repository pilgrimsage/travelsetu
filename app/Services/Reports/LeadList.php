<?php

namespace App\Services\Reports;

use App\Enums\TripStatus;
use App\Exports\SheetExport;
use App\Models\Lead;
use App\Models\Trip;
use App\Services\Payments\Ledger;
use App\Services\Trips\TripReadiness;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Excel as Format;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Leads as rows for a table or a file, with what Pipeline, Bookings, Documents
 * and Payments say about each of them.
 */
class LeadList
{
    public const COLUMNS = [
        'name' => 'Customer', 'ref' => 'Reference', 'destination' => 'Destination', 'priority' => 'Priority', 'status' => 'Status', 'pipeline' => 'Pipeline',
        'booking' => 'Booking', 'documents' => 'Documents', 'payment' => 'Payment', 'owner' => 'Owner', 'value' => 'Value',
        'next' => 'Next action', 'follow_up' => 'Next follow-up', 'source' => 'Source', 'phone' => 'Phone', 'email' => 'Email', 'created' => 'Enquiry date',
    ];

    public function __construct(private readonly LeadPool $pool, private readonly TripReadiness $readiness, private readonly Ledger $ledger) {}

    public static function with(Builder $query): Builder
    {
        return $query->with(['assignee', 'trip' => fn ($q) => $q->with([...TripReadiness::WITH, 'ledgerEntries'])]);
    }

    public function row(Lead $lead): array
    {
        $trip = $lead->trip;

        return [
            'id' => $lead->id, 'name' => $lead->name, 'ref' => $lead->ref, 'destination' => $lead->destination, 'nights' => $lead->nights,
            'priority' => $this->pool->priorityOf($lead), 'status' => $lead->status->label(), 'pipeline' => $lead->stage->label(),
            'booking' => $this->booking($trip), 'documents' => $trip && $trip->status !== TripStatus::Cancelled ? $this->readiness->for($trip)['percent'] : null,
            'payment' => $this->payment($lead, $trip), 'owner' => $lead->assignee?->name, 'value' => $lead->booked_amount ?? $lead->quoted_amount,
            'next' => $lead->next_action ?? $lead->ai_suggestion, 'follow_up' => $lead->next_follow_up_at?->toIso8601String(), 'source' => $lead->channel->label(),
            'phone' => $lead->phone, 'email' => $lead->email, 'created' => $lead->created_at->toIso8601String(),
        ];
    }

    /** @param array<int, string> $columns */
    public function export(Builder $query, string $title, array $columns, string $format = 'xlsx'): string
    {
        $columns = array_values(array_intersect($columns ?: array_keys(self::COLUMNS), array_keys(self::COLUMNS)));
        $rows = [array_map(fn (string $column) => self::COLUMNS[$column], $columns)];
        $zone = agency()->timezone;

        // In the order of the query, so the file reads like the screen.
        foreach (self::with($query)->lazy(300) as $lead) {
            $row = $this->row($lead);
            $rows[] = array_map(fn (string $column) => match ($column) {
                'priority' => LeadPool::PRIORITIES[$row['priority']],
                'documents' => $row['documents'] === null ? '' : $row['documents'].'%',
                'follow_up' => $lead->next_follow_up_at?->setTimezone($zone)->format('Y-m-d H:i') ?? '',
                'created' => $lead->created_at->setTimezone($zone)->format('Y-m-d'),
                default => $row[$column] ?? '',
            }, $columns);
        }

        return Excel::raw(new SheetExport($rows, $title), $format === 'csv' ? Format::CSV : Format::XLSX);
    }

    private function booking(?Trip $trip): string
    {
        return match (true) {
            $trip === null, $trip->status === TripStatus::Cancelled => 'Not booked',
            $trip->status === TripStatus::AwaitingAdvance => 'Waiting for advance',
            $trip->status === TripStatus::Preparing => $this->readiness->suppliersConfirmed($trip) ? 'Booking done' : 'Booking pending',
            default => $trip->status->label(),
        };
    }

    private function payment(Lead $lead, ?Trip $trip): string
    {
        if ($trip === null || $trip->status === TripStatus::Cancelled) {
            return $lead->quoted_amount ? 'Quote sent' : 'Nothing yet';
        }

        return ['refund' => 'Refund', 'overdue' => 'Overdue', 'awaiting_advance' => 'Waiting for advance', 'balance_due' => 'Advance paid', 'settled' => 'Paid in full'][$this->ledger->bucket($trip)];
    }
}
