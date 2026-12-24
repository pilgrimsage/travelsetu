<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Enums\TripStatus;
use App\Models\Lead;
use App\Models\Trip;
use App\Services\Trips\TripReadiness;

/**
 * Places a lead in the four stages of the agency's work and lists what must be
 * true before it can move on.
 *
 *   1 Enquiry to Quote          marketing and sales
 *   2 Quote to Confirmed        sales and accounts
 *   3 Booking to Travel-ready   operations
 *   4 Travel to Repeat          support and marketing
 */
class LeadJourney
{
    public const STAGES = [
        1 => ['name' => 'Enquiry to Quote', 'team' => 'Marketing and Sales'],
        2 => ['name' => 'Quote to Confirmed', 'team' => 'Sales and Accounts'],
        3 => ['name' => 'Booking to Travel-ready', 'team' => 'Operations'],
        4 => ['name' => 'Travel to Repeat', 'team' => 'Support and Marketing'],
    ];

    public function __construct(private readonly TripReadiness $readiness) {}

    /** Stage 1 to 4, or 0 when the lead is closed. */
    public function stage(Lead $lead, ?Trip $trip = null): int
    {
        if ($lead->status->isClosed()) {
            return 0;
        }
        if ($trip !== null && in_array($trip->status, [TripStatus::Travelling, TripStatus::Completed], true)) {
            return 4;
        }
        if ($lead->status === LeadStatus::Won || ($trip !== null && in_array($trip->status, [TripStatus::Preparing, TripStatus::Ready], true))) {
            return 3;
        }

        return in_array($lead->status, [LeadStatus::ItinerarySent, LeadStatus::Negotiating], true) ? 2 : 1;
    }

    /** One short line on where things are, shown in the leads list. */
    public function position(Lead $lead, ?Trip $trip = null): array
    {
        $stage = $this->stage($lead, $trip);
        $today = agency()->today();

        $detail = match ($stage) {
            0 => $lead->status === LeadStatus::Dormant ? 'Dormant' : 'Lost'.($lead->lost_reason ? ": {$lead->lost_reason}" : ''),
            1 => $lead->status->label(),
            2 => $lead->confirmed_at ? 'Waiting for the advance' : $lead->status->label(),
            3 => $trip && $today->diffInDays($trip->starts_on, false) <= 30 ? 'Documents and confirmations' : 'Preparing',
            4 => $trip?->status === TripStatus::Travelling ? 'Travelling now' : 'Back home',
        };

        return ['stage' => $stage, 'name' => self::STAGES[$stage]['name'] ?? 'Closed', 'team' => self::STAGES[$stage]['team'] ?? null, 'detail' => $detail];
    }

    /**
     * The checks for the current stage. "key" is set on the ones a person
     * ticks by hand; the rest come from real data.
     *
     * @return array<int, array{label: string, met: bool, key?: string}>
     */
    public function gates(Lead $lead, ?Trip $trip = null): array
    {
        $manual = $lead->gates ?? [];

        return match ($this->stage($lead, $trip)) {
            1 => [
                ['label' => 'Contact can be reached', 'met' => filled($lead->phone) || filled($lead->email)],
                ['label' => 'Travel date is known', 'met' => $lead->travel_date !== null],
                ['label' => 'Group size is known', 'met' => (bool) $lead->adults],
                ['label' => 'Budget or hotel category is known', 'met' => $lead->budget_per_person || $lead->hotel_category],
                ['label' => 'Quote is sent', 'met' => $lead->quoted_amount !== null],
            ],
            2 => [
                ['label' => 'Traveller has said yes', 'met' => $lead->confirmed_at !== null],
                ['label' => 'Advance is received', 'met' => $lead->won_at !== null],
                ['label' => 'Passport and ID asked for with the payment link', 'met' => (bool) ($manual['ids_requested'] ?? false), 'key' => 'ids_requested'],
            ],
            3 => $trip === null ? [] : [
                ['label' => 'Documents are checked', 'met' => $this->readiness->documentsVerified($trip)],
                ['label' => 'Every supplier is confirmed', 'met' => $this->readiness->suppliersConfirmed($trip)],
                ['label' => 'Travel pack is approved by a person', 'met' => $trip->pack_approved_at !== null],
            ],
            4 => [
                ['label' => 'Feedback is collected', 'met' => (bool) $trip?->review?->submitted_at],
                ['label' => 'Added to after-sales', 'met' => $trip?->completed_at !== null && $lead->customer?->marketing_paused_at === null],
            ],
            default => [],
        };
    }

    /**
     * The row of steps on top of the lead page.
     *
     * @return array<int, array{label: string, done: bool, current: bool}>
     */
    public function steps(Lead $lead, ?Trip $trip = null): array
    {
        $done = [
            'Enquiry' => true,
            'Quote' => $lead->quoted_amount !== null,
            'Booked' => $lead->won_at !== null,
            'Travel-ready' => $trip !== null && ($trip->status === TripStatus::Ready || $trip->pack_sent_at !== null || in_array($trip->status, [TripStatus::Travelling, TripStatus::Completed], true)),
            'Travelled' => $trip?->status === TripStatus::Completed,
            'Review' => (bool) $trip?->review?->submitted_at,
        ];

        $current = array_search(false, $done, true);
        $steps = [];
        foreach ($done as $label => $isDone) {
            $steps[] = ['label' => $label, 'done' => $isDone, 'current' => $label === $current && ! $lead->status->isClosed()];
        }

        return $steps;
    }
}
